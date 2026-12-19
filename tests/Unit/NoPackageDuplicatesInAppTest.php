<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * These classes are owned by a package under packages/. Their old copies under
 * app/ were unreachable and drifted out of date, so they were deleted.
 * Fails if a copy is reintroduced; extend the package class instead.
 */
class NoPackageDuplicatesInAppTest extends TestCase
{
    /** @return array<string, array{string, string}> app path => package path */
    public static function removedDuplicates(): array
    {
        $pairs = [
            'Services/eTIMS/EtimsService.php' => 'kenya-tax/src/Services/EtimsService.php',
            'Http/Controllers/Web/EtimsController.php' => 'kenya-tax/src/Http/Controllers/EtimsController.php',
            'Services/Payroll/KenyaPayrollService.php' => 'kenya-payroll/src/Services/KenyaPayrollService.php',
            'Services/Payroll/PayrollRunService.php' => 'kenya-payroll/src/Services/PayrollRunService.php',
            'Http/Controllers/Web/PayrollController.php' => 'kenya-payroll/src/Http/Controllers/PayrollController.php',
            'Http/Controllers/Web/HRController.php' => 'hr/src/Http/Controllers/HRController.php',
            'Http/Controllers/Web/ClientController.php' => 'clients/src/Http/Controllers/ClientController.php',
            'Http/Controllers/Web/ClientFollowUpController.php' => 'clients/src/Http/Controllers/ClientFollowUpController.php',
            'Http/Controllers/Web/ClientReportController.php' => 'clients/src/Http/Controllers/ClientReportController.php',
            'Http/Controllers/Web/AccountingController.php' => 'accounting/src/Http/Controllers/AccountingController.php',
            'Http/Controllers/Web/Accounting/ChartOfAccountsController.php' => 'accounting/src/Http/Controllers/ChartOfAccountsController.php',
            'Http/Controllers/Web/Accounting/FinancialReportsController.php' => 'accounting/src/Http/Controllers/FinancialReportsController.php',
            'Http/Controllers/Web/Accounting/JournalEntryController.php' => 'accounting/src/Http/Controllers/JournalEntryController.php',
            'Http/Controllers/Web/ExpenseController.php' => 'accounting/src/Http/Controllers/ExpenseController.php',
            'Http/Controllers/Web/FinancingController.php' => 'accounting/src/Http/Controllers/FinancingController.php',
            'Http/Controllers/Web/InvoiceController.php' => 'accounting/src/Http/Controllers/InvoiceController.php',
            'Http/Controllers/Web/PaymentController.php' => 'accounting/src/Http/Controllers/PaymentController.php',
            'Jobs/RefreshForexRatesJob.php' => 'accounting/src/Jobs/RefreshForexRatesJob.php',
            'Jobs/SendPaymentReceiptJob.php' => 'accounting/src/Jobs/SendPaymentReceiptJob.php',
            'Mail/InvoiceMail.php' => 'accounting/src/Mail/InvoiceMail.php',
            'Services/Accounting/FinancialStatementService.php' => 'accounting/src/Services/FinancialStatementService.php',
            'Services/Accounting/PostingEngine.php' => 'accounting/src/Services/PostingEngine.php',
            'Services/CashFlowForecastService.php' => 'accounting/src/Services/CashFlowForecastService.php',
            'Services/Financing/InvoiceFinancingService.php' => 'accounting/src/Services/Financing/InvoiceFinancingService.php',
            'Services/Forex/ForexService.php' => 'accounting/src/Services/Forex/ForexService.php',
            'Services/Ocr/ReceiptOcrService.php' => 'accounting/src/Services/Ocr/ReceiptOcrService.php',
            'Http/Controllers/Web/MobileMoneyWebhookController.php' => 'kenya-payments/src/Http/Controllers/MobileMoneyWebhookController.php',
            'Http/Middleware/VerifyWebhookToken.php' => 'kenya-payments/src/Http/Middleware/VerifyWebhookToken.php',
            'Models/MobileMoneyRequest.php' => 'kenya-payments/src/Models/MobileMoneyRequest.php',
            'Policies/MobileMoneyRequestPolicy.php' => 'kenya-payments/src/Policies/MobileMoneyRequestPolicy.php',
            'Services/MobileMoney/MobileMoneyService.php' => 'kenya-payments/src/Services/MobileMoneyService.php',
            'Services/MobileMoney/PosStkPushAddendum.php' => 'kenya-payments/src/Services/PosStkPushAddendum.php',
        ];

        $cases = [];
        foreach ($pairs as $app => $package) {
            $cases[$app] = [$app, $package];
        }

        return $cases;
    }

    #[DataProvider('removedDuplicates')]
    public function test_class_lives_only_in_its_package(string $app, string $package): void
    {
        $root = dirname(__DIR__, 2);

        $this->assertFileExists("$root/packages/$package");
        $this->assertFileDoesNotExist("$root/app/$app", "Duplicate of packages/$package is back in app/.");
    }
}
