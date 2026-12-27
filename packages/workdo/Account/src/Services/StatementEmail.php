<?php

namespace Workdo\Account\Services;

use App\Support\ProvisionalFeatures;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Workdo\Account\Models\Customer;

/**
 * Finance phase 2, item 22: email a customer their statement (HTML in the body, Excel attached).
 * Off by default: the company switch statement_email_enabled must be on AND the finance email server lock
 * open (FINANCE_EMAIL_DELIVERY). Sending: StatementEmailSender (no queue worker needed).
 */
class StatementEmail
{
    public const ENABLED = 'statement_email_enabled';

    public static function enabled(int|string|null $company = null): bool
    {
        return ProvisionalFeatures::emailOn(self::ENABLED, $company ?? creatorId());
    }

    /** The address the statement goes to, or null when the customer has no valid one. */
    public static function recipient(Customer $customer): ?string
    {
        $email = trim((string) $customer->contact_person_email);

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    /** Subject, HTML body and spreadsheet bytes for the statement of $customer between the dates. */
    public function build(Customer $customer, ?string $start, ?string $end): array
    {
        $statement = app(CustomerWorkspaceService::class)->statementExport($customer, new Request(array_filter(['start_date' => $start, 'end_date' => $end])));
        $company = (int) $customer->created_by;
        $companyName = company_setting('company_name', $company) ?: __('Our company');
        $currency = $statement['base_currency'] ?? '';
        $money = fn ($value) => e($currency.' '.number_format((float) $value, 2));
        $period = $start || $end ? e(($start ?: '…').' – '.($end ?: '…')) : e(__('All dates'));

        $rows = '';
        foreach ($statement['data'] as $row) {
            $rows .= '<tr><td>'.e($row['date']).'</td><td>'.e(ucwords(str_replace('_', ' ', $row['type']))).' '.e($row['number']).'</td>'
                .'<td style="text-align:right">'.$money($row['debit']).'</td><td style="text-align:right">'.$money($row['credit']).'</td>'
                .'<td style="text-align:right">'.$money($row['running_balance']).'</td></tr>';
        }
        $name = e($customer->company_name ?: $customer->contact_person_name ?: __('Customer'));
        $html = '<p>'.e(__('Dear')).' '.$name.',</p>'
            .'<p>'.e(__('Please find your account statement below and attached.')).' '.e(__('Period')).': '.$period.'</p>'
            .'<table cellpadding="6" cellspacing="0" border="1" style="border-collapse:collapse;width:100%;font-size:13px">'
            .'<tr><th align="left">'.e(__('Date')).'</th><th align="left">'.e(__('Transaction')).'</th><th>'.e(__('Debit')).'</th><th>'.e(__('Credit')).'</th><th>'.e(__('Balance')).'</th></tr>'
            .'<tr><td></td><td>'.e(__('Opening balance')).'</td><td></td><td></td><td style="text-align:right">'.$money($statement['opening_balance']).'</td></tr>'
            .$rows
            .'<tr><td></td><td><strong>'.e(__('Closing balance')).'</strong></td><td></td><td></td><td style="text-align:right"><strong>'.$money($statement['closing_balance']).'</strong></td></tr>'
            .'</table><p>'.e($companyName).'</p>';

        return [
            'subject' => __('Account statement from :company', ['company' => $companyName]),
            'html' => $html,
            'attachment_name' => 'statement-'.preg_replace('/[^A-Za-z0-9_-]/', '', (string) $customer->customer_code ?: (string) $customer->id).'.xlsx',
            'attachment' => $this->spreadsheet($statement),
            'closing_balance' => (float) $statement['closing_balance'],
            'lines' => (int) ($statement['total'] ?? count($statement['data'])),
        ];
    }

    private function spreadsheet(array $statement): string
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Statement');
        $sheet->fromArray([[__('Date'), __('Type'), __('Number'), __('Debit'), __('Credit'), __('Running Balance')]]);
        $line = 2;
        $sheet->setCellValueExplicit('C'.$line, __('Opening balance'), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValue('F'.$line, (float) $statement['opening_balance']);
        foreach ($statement['data'] as $row) {
            $line++;
            // Text cells are written as text, so a value starting with "=" is never a formula.
            foreach (['A' => $row['date'], 'B' => $row['type'], 'C' => $row['number']] as $column => $text) {
                $sheet->setCellValueExplicit($column.$line, (string) $text, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            }
            $sheet->setCellValue('D'.$line, (float) $row['debit']);
            $sheet->setCellValue('E'.$line, (float) $row['credit']);
            $sheet->setCellValue('F'.$line, (float) $row['running_balance']);
        }
        $line++;
        $sheet->setCellValueExplicit('C'.$line, __('Closing balance'), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValue('F'.$line, (float) $statement['closing_balance']);

        ob_start();
        (new Xlsx($book))->save('php://output');

        return (string) ob_get_clean();
    }
}
