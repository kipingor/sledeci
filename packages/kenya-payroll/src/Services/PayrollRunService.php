<?php

namespace Sledeci\KenyaPayroll\Services;

use App\Models\CompanySetting;
use Sledeci\KenyaPayroll\Models\Employee;
use Sledeci\KenyaPayroll\Models\PayrollRun;
use Sledeci\KenyaPayroll\Models\Payslip;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Sledeci\Core\Contracts\LedgerPoster;
use Sledeci\Core\Contracts\PendingLedgerEntries;

/**
 * Orchestrates the lifecycle of a payroll run: creation, computation of
 * payslips for all active employees, approval, and marking as paid.
 *
 * Delegates the actual statutory math (PAYE, NSSF, SHIF, Housing Levy) to
 * KenyaPayrollService so this class only handles persistence and run state.
 */
class PayrollRunService implements PendingLedgerEntries
{
    public function __construct(
        private readonly KenyaPayrollService $calculator,
        private readonly ?LedgerPoster $ledger = null,
    ) {
    }

    public function create(int $year, int $month, ?string $notes = null): PayrollRun
    {
        return PayrollRun::create([
            'created_by' => Auth::id(),
            'year' => $year,
            'month' => $month,
            'reference' => sprintf('PAYROLL-%d-%02d', $year, $month),
            'status' => 'draft',
            'notes' => $notes,
        ]);
    }

    /**
     * Compute payslips for every active employee against this run.
     * Safe to re-run on a draft run — payslips are upserted per employee.
     *
     * @return int Number of employees processed.
     */
    public function compute(PayrollRun $run): int
    {
        if (! $run->canCompute()) {
            throw new RuntimeException('Only draft or processing payroll runs can be computed.');
        }

        return DB::transaction(function () use ($run) {
            $employees = Employee::where('active', true)->get();

            // Re-computing must not leave payslips for employees who are no longer active
            // (they would otherwise be approved and marked paid with stale figures).
            $run->payslips()->whereNotIn('employee_id', $employees->pluck('id'))->delete();

            $totals = [
                'total_gross' => 0.0,
                'total_paye' => 0.0,
                'total_nhif' => 0.0,
                'total_nssf' => 0.0,
                'total_housing_levy' => 0.0,
                'total_net' => 0.0,
                'total_employer_nssf' => 0.0,
            ];

            foreach ($employees as $employee) {
                $result = $this->calculator->compute(
                    basicSalary: (float) $employee->basic_salary,
                    houseAllowance: (float) $employee->house_allowance,
                    transportAllowance: (float) $employee->transport_allowance,
                    otherAllowances: (float) $employee->other_allowances,
                    helb: (float) $employee->helb_deduction,
                );

                Payslip::updateOrCreate(
                    [
                        'payroll_run_id' => $run->id,
                        'employee_id' => $employee->id,
                    ],
                    [
                        'basic_salary' => $employee->basic_salary,
                        'house_allowance' => $employee->house_allowance,
                        'transport_allowance' => $employee->transport_allowance,
                        'other_allowances' => $employee->other_allowances,
                        'gross_pay' => $result['gross_pay'],
                        'paye' => $result['paye'],
                        'nhif' => $result['nhif'],
                        'nssf_employee' => $result['nssf_employee'],
                        'nssf_employer' => $result['nssf_employer'],
                        'housing_levy' => $result['housing_levy'],
                        'helb' => $result['helb'],
                        'other_deductions' => $result['other_deductions'],
                        'total_deductions' => $result['total_deductions'],
                        'net_pay' => $result['net_pay'],
                        'payment_status' => 'pending',
                    ]
                );

                $totals['total_gross'] += $result['gross_pay'];
                $totals['total_paye'] += $result['paye'];
                $totals['total_nhif'] += $result['nhif'];
                $totals['total_nssf'] += $result['nssf_employee'];
                $totals['total_housing_levy'] += $result['housing_levy'];
                $totals['total_net'] += $result['net_pay'];
                $totals['total_employer_nssf'] += $result['nssf_employer'];
            }

            $run->update([...$totals, 'status' => 'processing']);

            return $employees->count();
        });
    }

    public function approve(PayrollRun $run, ?int $approverId = null): void
    {
        if ($run->status !== 'processing') {
            throw new RuntimeException('Only a computed (processing) run can be approved.');
        }

        // Separation of duties: honour the company's global maker-checker switch.
        if ($approverId !== null
            && $approverId === (int) $run->created_by
            && CompanySetting::current()->maker_checker_enabled) {
            throw new RuntimeException('Maker-checker: a payroll run must be approved by someone other than its creator.');
        }

        $run->update(['status' => 'approved']);
        rescue(fn () => $this->postToLedger($run));
    }

    public function markPaid(PayrollRun $run, string $paymentDate): void
    {
        if ($run->status !== 'approved') {
            throw new RuntimeException('Only an approved run can be marked as paid.');
        }

        DB::transaction(function () use ($run, $paymentDate) {
            $run->update([
                'status' => 'paid',
                'payment_date' => $paymentDate,
            ]);

            $run->payslips()->update([
                'payment_status' => 'paid',
                'paid_at' => now(),
            ]);
        });

        // A run approved before automatic posting waits for "Post Pending" as a whole.
        if ($run->journal_entry_id) {
            rescue(fn () => $this->postToLedger($run));
        }
    }

    public function pendingCount(?\DateTimeInterface $upTo = null): int
    {
        return $this->ledger
            ? PayrollRun::awaitingLedger()
                ->when($upTo, fn ($q) => $q->whereRaw('year * 100 + month <= ?', [(int) $upTo->format('Ym')]))
                ->count()
            : 0;
    }

    public function postPending(): array
    {
        $posted = 0;
        $errors = [];

        foreach ($this->ledger ? PayrollRun::awaitingLedger()->get() : [] as $run) {
            try {
                $this->postToLedger($run);
                $posted++;
            } catch (\Throwable $e) {
                $errors[] = "Payroll {$run->reference}: {$e->getMessage()}";
            }
        }

        return ['posted' => $posted, 'errors' => $errors];
    }

    /** Salary cost and what is owed at month end; then the bank payment once the run is marked paid. */
    private function postToLedger(PayrollRun $run): void
    {
        if (! $this->ledger) {
            return;
        }

        DB::transaction(function () use ($run) {
            $locked = PayrollRun::awaitingLedger()->lockForUpdate()->find($run->id);
            if (! $locked) {
                return;
            }

            $label = "Payroll {$locked->periodLabel()}";
            $net = (float) $locked->total_net;

            if (! $locked->journal_entry_id) {
                $gross = (float) $locked->total_gross;
                $paye = (float) $locked->total_paye;
                $shif = (float) $locked->total_nhif;
                $nssf = (float) $locked->total_nssf;
                $levy = (float) $locked->total_housing_levy;
                $employerNssf = (float) $locked->total_employer_nssf;

                $locked->update(['journal_entry_id' => $this->ledger->post(PayrollRun::class, $locked->id, [
                    ['account' => '8100', 'debit' => $gross, 'memo' => 'Gross pay'],
                    // The employer matches the housing levy; it is not on the payslip.
                    ['account' => '8120', 'debit' => round($employerNssf + $levy, 2), 'memo' => 'Employer NSSF and housing levy'],
                    ['account' => '3210', 'credit' => $net, 'memo' => 'Net pay owed to staff'],
                    ['account' => '3220', 'credit' => $paye, 'memo' => 'PAYE'],
                    ['account' => '3230', 'credit' => $shif, 'memo' => 'SHIF'],
                    ['account' => '3240', 'credit' => round($nssf + $employerNssf, 2), 'memo' => 'NSSF, employee and employer'],
                    ['account' => '3250', 'credit' => round($levy * 2, 2), 'memo' => 'Housing levy, employee and employer'],
                    ['account' => '3260', 'credit' => round($gross - $paye - $shif - $nssf - $levy - $net, 2), 'memo' => 'HELB and other deductions'],
                ], [
                    'type' => 'accrual',
                    'date' => Carbon::create($locked->year, $locked->month, 1)->endOfMonth(),
                    'memo' => $label,
                ])]);
            }

            if ($locked->status === 'paid' && ! $locked->payment_journal_entry_id) {
                $locked->update(['payment_journal_entry_id' => $this->ledger->post(PayrollRun::class, $locked->id, [
                    ['account' => '3210', 'debit' => $net, 'memo' => 'Net pay owed to staff'],
                    ['account' => '1020', 'credit' => $net, 'memo' => 'Salaries paid'],
                ], ['type' => 'payment', 'date' => $locked->payment_date, 'memo' => "{$label} — salaries paid"])]);
            }
        });

        $run->refresh();
    }
}
