<?php
declare(strict_types=1);

class InvoicePdfService
{
    public static function generate(array $inv): string
    {
        $lines = [
            'SMS MONSTER',
            'IPRN & Traffic Management Platform',
            '',
            'INVOICE: ' . ($inv['invoice_number'] ?? ''),
            'Date (UTC): ' . ($inv['created_at'] ?? ''),
            '',
            'Billed To: ' . ($inv['user_name'] ?? '') . ' (' . ($inv['user_email'] ?? '') . ')',
            'Agent: ' . ($inv['agent_name'] ?? ''),
            'Payment Method: ' . ($inv['method_name'] ?? '') . ' - ' . ($inv['account_details'] ?? ''),
            'Transaction Ref: ' . ($inv['transaction_reference'] ?? 'N/A'),
            'Status: ' . strtoupper((string)($inv['pay_status'] ?? '')),
            '',
            'Billing Period: ' . ($inv['billing_period'] ?? ''),
            'Total Billable SMS: ' . number_format((int)($inv['total_billable_sms'] ?? 0)),
            'Total Amount: $' . number_format((float)($inv['total_amount'] ?? 0), 4),
        ];
        $content = "BT /F1 16 Tf 50 800 Td ";
        $first = true;
        foreach ($lines as $i => $line) {
            $esc = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $line);
            $size = $i === 0 ? 18 : 11;
            $content .= "/F1 {$size} Tf ";
            if (!$first) {
                $content .= "0 -22 Td ";
            }
            $content .= "({$esc}) Tj ";
            $first = false;
        }
        $content .= "ET";
        $objects = [];
        $objects[] = "<< /Type /Catalog /Pages 2 0 R >>";
        $objects[] = "<< /Type /Pages /Kids [3 0 R] /Count 1 >>";
        $objects[] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>";
        $objects[] = "<< /Length " . strlen($content) . " >>\nstream\n" . $content . "\nendstream";
        $objects[] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>";
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $obj) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n" . $obj . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $off) {
            $pdf .= sprintf("%010d 00000 n \n", $off);
        }
        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
        return $pdf;
    }
}
