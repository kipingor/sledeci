<?php

namespace Sledeci\Accounting\Services\Financing;

use Sledeci\Accounting\Models\Invoice;
use Sledeci\Accounting\Models\Payment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * InvoiceFinancingService
 *
 * Generates a lender-ready receivables report for invoice financing.
 *
 * Used by fintechs such as Pezesha, Lipa Later, Stanbic, and KCB
 * Invoice Discounting to assess creditworthiness of a business based
 * on its outstanding and historical receivables quality.
 *
 * Report sections:
 *  1. Aged receivables (0-30, 31-60, 61-90, 90+ days)
 *  2. Days Sales Outstanding (DSO) — rolling 90-day
 *  3. Collection efficiency (paid vs billed in last 90 days)
 *  4. Top debtor concentration risk
 *  5. Historical payment behaviour per client
 *  6. Financing eligibility score (0–100)
 */
class InvoiceFinancingService
{
    /**
     * Build the full financing readiness report.
     *
     * @param  string  $functionalCurrency  e.g. 'KES'
     * @return array
     */
    public function buildReport(string $functionalCurrency = 'KES'): array
    {
        $now = Carbon::now();

        // ── Outstanding invoices (not cancelled, not fully paid) ───────────
        $outstanding = Invoice::whereNotIn('status', ['draft', 'cancelled', 'paid'])
            ->with('client:id,name,email,phone')
            ->get();

        // ── Aged buckets ───────────────────────────────────────────────────
        $aged = [
            '0_30'  => ['label' => '0 – 30 days',   'invoices' => [], 'total' => 0],
            '31_60' => ['label' => '31 – 60 days',  'invoices' => [], 'total' => 0],
            '61_90' => ['label' => '61 – 90 days',  'invoices' => [], 'total' => 0],
            '90plus'=> ['label' => '90+ days',       'invoices' => [], 'total' => 0],
        ];

        $totalOutstanding = 0;

        foreach ($outstanding as $inv) {
            $daysPastDue = max(0, (int) $now->diffInDays($inv->due_date, false) * -1);
            $amountDue   = $inv->amountDue();
            $totalOutstanding += $amountDue;

            $entry = [
                'id'           => $inv->id,
                'number'       => $inv->number,
                'client'       => $inv->client?->name,
                'amount_due'   => $amountDue,
                'due_date'     => $inv->due_date?->toDateString(),
                'days_past_due'=> $daysPastDue,
                'currency'     => $inv->currency,
            ];

            if ($daysPastDue <= 30)      { $aged['0_30']['invoices'][]   = $entry; $aged['0_30']['total']   += $amountDue; }
            elseif ($daysPastDue <= 60)  { $aged['31_60']['invoices'][]  = $entry; $aged['31_60']['total']  += $amountDue; }
            elseif ($daysPastDue <= 90)  { $aged['61_90']['invoices'][]  = $entry; $aged['61_90']['total']  += $amountDue; }
            else                         { $aged['90plus']['invoices'][]  = $entry; $aged['90plus']['total'] += $amountDue; }
        }

        // ── DSO (Days Sales Outstanding) — rolling 90-day ────────────────
        $dso = $this->computeDso($totalOutstanding, 90);

        // ── Collection efficiency ─────────────────────────────────────────
        $since90 = $now->copy()->subDays(90);
        $billed90 = Invoice::whereNotIn('status', ['draft', 'cancelled'])
            ->where('issue_date', '>=', $since90)
            ->sum('total');
        $collected90 = Payment::where('paid_at', '>=', $since90)->sum('amount');
        $collectionEfficiency = $billed90 > 0
            ? round(($collected90 / $billed90) * 100, 1)
            : 0;

        // ── Debtor concentration ──────────────────────────────────────────
        $debtorConcentration = $outstanding
            ->groupBy('client_id')
            ->map(function ($invoices, $clientId) use ($totalOutstanding) {
                $client = $invoices->first()->client;
                $total  = $invoices->sum(fn ($i) => $i->amountDue());
                return [
                    'client_id'   => $clientId,
                    'client_name' => $client?->name ?? 'Unknown',
                    'total_due'   => round($total, 2),
                    'pct_of_book' => $totalOutstanding > 0
                        ? round(($total / $totalOutstanding) * 100, 1)
                        : 0,
                    'invoice_count' => $invoices->count(),
                ];
            })
            ->sortByDesc('total_due')
            ->values()
            ->take(10);

        // ── Historical payment behaviour ───────────────────────────────────
        $paymentBehaviour = $this->computePaymentBehaviour();

        // ── Financing score ───────────────────────────────────────────────
        $breakdown = $this->scoreBreakdown(
            dso:                  $dso,
            collectionEfficiency: $collectionEfficiency,
            // With nothing outstanding the whole book is current and nothing is 90+ days late.
            pctCurrent:           $totalOutstanding > 0 ? ($aged['0_30']['total'] / $totalOutstanding) * 100 : 100,
            pct90Plus:            $totalOutstanding > 0 ? ($aged['90plus']['total'] / $totalOutstanding) * 100 : 0,
        );
        $score = max(0, min(100, array_sum(array_column($breakdown, 'points'))));

        // ── Financing eligibility summary ─────────────────────────────────
        $eligibleReceivables = $aged['0_30']['total'] + $aged['31_60']['total'];
        $advanceRate = $this->advanceRate($score);
        $estimatedFacility = round($eligibleReceivables * $advanceRate, 2);

        return [
            'generated_at'         => $now->toIso8601String(),
            'functional_currency'  => $functionalCurrency,
            'summary' => [
                'total_outstanding'    => round($totalOutstanding, 2),
                'eligible_receivables' => round($eligibleReceivables, 2),
                'dso_days'             => $dso,
                'collection_efficiency'=> $collectionEfficiency,
                'financing_score'      => $score,
                'score_label'          => $this->scoreLabel($score),
                'estimated_facility'   => $estimatedFacility,
                'advance_rate_pct'     => $advanceRate * 100,
                // No invoices issued in 90 days: DSO and collection efficiency cannot be measured yet.
                'has_recent_billing'   => $billed90 > 0,
            ],
            'score_breakdown'      => $breakdown,
            'aged_receivables'     => $aged,
            'debtor_concentration' => $debtorConcentration,
            'payment_behaviour'    => $paymentBehaviour,
            'recommendations'      => $this->buildRecommendations($score, $dso, $collectionEfficiency, $aged),
        ];
    }

    // ── DSO Calculation ───────────────────────────────────────────────────

    /**
     * DSO = what customers owe you now ÷ what you bill per day (last $days days).
     * With nothing billed in the window: 0 if nothing is owed, else capped at 999 (worst band).
     */
    private function computeDso(float $outstanding, int $days = 90): float
    {
        $dailyRevenue = Invoice::whereNotIn('status', ['draft', 'cancelled'])
            ->where('issue_date', '>=', now()->subDays($days))
            ->sum('total') / $days;

        if ($dailyRevenue <= 0) return $outstanding > 0 ? 999.0 : 0.0;

        return min(999.0, round($outstanding / $dailyRevenue, 1));
    }

    // ── Payment behaviour per client ─────────────────────────────────────

    private function computePaymentBehaviour(): array
    {
        return DB::table('invoices as i')
            ->join('payments as p', 'p.invoice_id', '=', 'i.id')
            ->join('users as u', 'u.id', '=', 'i.client_id')
            ->whereNotIn('i.status', ['draft', 'cancelled'])
            ->whereNotNull('i.due_date')
            ->selectRaw("
                i.client_id,
                u.name as client_name,
                COUNT(DISTINCT i.id) as invoice_count,
                AVG(DATEDIFF(p.paid_at, i.due_date)) as avg_days_to_pay,
                SUM(p.amount) as total_paid,
                MAX(DATEDIFF(p.paid_at, i.due_date)) as worst_delay_days
            ")
            ->groupBy('i.client_id', 'u.name')
            ->orderByDesc('total_paid')
            ->limit(20)
            ->get()
            ->map(fn ($row) => [
                'client_id'         => $row->client_id,
                'client_name'       => $row->client_name,
                'invoice_count'     => (int)   $row->invoice_count,
                'avg_days_to_pay'   => round((float) $row->avg_days_to_pay, 1),
                'total_paid'        => round((float) $row->total_paid, 2),
                'worst_delay_days'  => (int)   $row->worst_delay_days,
                'pays_on_time'      => (float) $row->avg_days_to_pay <= 5,
            ])
            ->toArray();
    }

    // ── Financing score ───────────────────────────────────────────────────

    /**
     * The score is the sum of these four factors' points (capped 0–100). Each
     * entry says how the factor is measured and what raises it, for the report page.
     *
     * @return list<array{factor: string, value: string, points: int, max: int, explanation: string, how_to_improve: string}>
     */
    private function scoreBreakdown(
        float $dso,
        float $collectionEfficiency,
        float $pctCurrent,
        float $pct90Plus
    ): array {
        return [
            [
                'factor' => 'Days sales outstanding (DSO)',
                'value' => $dso . ' days',
                'points' => match (true) {
                    $dso <= 30 => 30,
                    $dso <= 45 => 25,
                    $dso <= 60 => 18,
                    $dso <= 90 => 10,
                    default => 3,
                },
                'max' => 30,
                'explanation' => 'How many days of sales are still unpaid: what customers owe you now divided by what you bill per day (last 90 days). 30 days or less earns full points.',
                'how_to_improve' => 'Shorten payment terms, invoice as soon as work is delivered, and chase invoices the day they fall due.',
            ],
            [
                'factor' => 'Collection efficiency',
                'value' => $collectionEfficiency . '%',
                'points' => match (true) {
                    $collectionEfficiency >= 95 => 30,
                    $collectionEfficiency >= 85 => 24,
                    $collectionEfficiency >= 70 => 16,
                    $collectionEfficiency >= 50 => 8,
                    default => 2,
                },
                'max' => 30,
                'explanation' => 'Payments received in the last 90 days as a share of what you invoiced in the same 90 days. 95% or more earns full points.',
                'how_to_improve' => 'Record every payment against its invoice in Sledeci (unrecorded payments count as uncollected), and add M-Pesa payment links to invoices.',
            ],
            [
                'factor' => 'Current receivables',
                'value' => round($pctCurrent, 1) . '%',
                'points' => match (true) {
                    $pctCurrent >= 80 => 25,
                    $pctCurrent >= 60 => 20,
                    $pctCurrent >= 40 => 12,
                    $pctCurrent >= 20 => 6,
                    default => 2,
                },
                'max' => 25,
                'explanation' => 'Share of the money owed to you that is not yet due or at most 30 days late. 80% or more earns full points.',
                'how_to_improve' => 'Send reminders before invoices fall due, and follow up on anything more than 30 days late first.',
            ],
            [
                'factor' => '90+ days overdue penalty',
                'value' => round($pct90Plus, 1) . '%',
                'points' => -match (true) {
                    $pct90Plus <= 5 => 0,
                    $pct90Plus <= 15 => 5,
                    $pct90Plus <= 30 => 10,
                    default => 15,
                },
                'max' => 0,
                'explanation' => 'Share of the money owed to you that is more than 90 days late. Up to 15 points come off when it is above 5%.',
                'how_to_improve' => 'Collect, settle or formally write off very old invoices (mark them cancelled once written off) so they stop weighing on the book.',
            ],
        ];
    }

    private function scoreLabel(int $score): string
    {
        return match (true) {
            $score >= 80 => 'Excellent',
            $score >= 65 => 'Good',
            $score >= 50 => 'Fair',
            $score >= 35 => 'Poor',
            default      => 'High Risk',
        };
    }

    private function advanceRate(int $score): float
    {
        return match (true) {
            $score >= 80 => 0.85,
            $score >= 65 => 0.75,
            $score >= 50 => 0.65,
            $score >= 35 => 0.50,
            default      => 0.40,
        };
    }

    private function buildRecommendations(int $score, float $dso, float $efficiency, array $aged): array
    {
        $recs = [];

        if ($dso > 60) {
            $recs[] = 'Your DSO of ' . $dso . ' days is above optimal. Send payment reminders earlier — at 7 and 14 days before due date.';
        }
        if ($efficiency < 80) {
            $recs[] = 'Collection efficiency is ' . $efficiency . '%. Enable M-Pesa payment links on invoices to reduce friction.';
        }
        if ($aged['90plus']['total'] > 0) {
            $recs[] = 'You have KES ' . number_format($aged['90plus']['total'], 0) . ' in 90+ day overdue invoices. Write these off or pursue formally to clean your book.';
        }
        if ($score < 65) {
            $recs[] = 'Consider shortening payment terms to 14 days for new clients and offering early-payment discounts.';
        }

        return $recs;
    }
}