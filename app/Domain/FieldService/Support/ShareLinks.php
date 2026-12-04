<?php

namespace App\Domain\FieldService\Support;

use App\Domain\FieldService\Models\ServiceReport;

/**
 * Tautan bagikan ke pelanggan (WhatsApp wa.me dan mailto), dengan isi pesan seperti aplikasi lama.
 * Hanya membuat URL; pengguna yang menekan kirim, dan PDF dilampirkan manual seperti sebelumnya.
 */
class ShareLinks
{
    /** Nomor ke format internasional: 0812.. -> 62812.., 62812.. tetap; selain itu dianggap nomor lokal. */
    public static function phone(?string $raw): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $raw);
        if ($digits === '' || $digits === null) {
            return null;
        }

        return match (true) {
            str_starts_with($digits, '62') => $digits,
            str_starts_with($digits, '0') => '62'.ltrim($digits, '0'),
            default => '62'.$digits,
        };
    }

    public static function email(ServiceReport $report): ?string
    {
        $email = trim((string) ($report->details['email'] ?? ''));

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    public static function surveyMessage(ServiceReport $report): string
    {
        return implode("\n", [
            $report->customer_name ? "Hello {$report->customer_name}," : 'Hello,',
            '',
            'We would greatly appreciate your feedback to help us improve our service.',
            'Please take a moment to complete the survey through the link below:',
            '',
            'Service Survey:',
            ServiceReportPdf::SURVEY_URL,
            '',
            'Thank you for your participation.',
        ]);
    }

    public static function surveyWhatsApp(ServiceReport $report): ?string
    {
        $phone = self::phone($report->customer_phone);

        return $phone ? "https://wa.me/{$phone}?text=".rawurlencode(self::surveyMessage($report)) : null;
    }

    public static function surveyEmail(ServiceReport $report): ?string
    {
        $to = self::email($report);

        return $to ? "mailto:{$to}?subject=".rawurlencode('Customer Satisfaction Survey').'&body='.rawurlencode(self::surveyMessage($report)) : null;
    }

    public static function reportWhatsApp(ServiceReport $report): ?string
    {
        $phone = self::phone($report->customer_phone);
        $text = implode("\n", array_filter(['Berikut laporan service Anda.', $report->customer_name ? "Customer: {$report->customer_name}" : '', "Dispatch: {$report->dispatch_no}"]));

        return $phone ? "https://wa.me/{$phone}?text=".rawurlencode($text) : null;
    }

    public static function reportEmail(ServiceReport $report): ?string
    {
        $to = self::email($report);
        if (! $to) {
            return null;
        }
        $d = $report->details ?? [];
        $jobs = array_map(fn ($key) => ServiceReport::JOB_TYPES[$key] ?? $key, (array) ($d['job_info'] ?? []));
        $body = implode("\n", [
            'Dear '.($report->customer_name ?: 'Customer').',',
            '',
            "Thank you for trusting us with your service needs. Below is the service report for the work we've completed:",
            "- Job No.: {$report->dispatch_no}",
            '- Job Type: '.($jobs ? implode(', ', $jobs) : '-'),
            '- Date: '.($report->status === 'done' && $report->completed_at ? $report->completed_at : $report->opened_at)->format('d M Y'),
            '- Service Result: '.(($d['conclusion'] ?? null) ?: ($d['service_description'] ?? null) ?: '-'),
            '',
            "We've completed the work satisfactorily and ensured that all issues have been resolved. If you have any questions or need further information, please don't hesitate to contact us.",
            '',
            'Thank you for your trust in us.',
            'Best regards,',
            ($d['fse_name'] ?? null) ?: ($d['carried_by'] ?? null) ?: 'FSE',
            '',
            'Attachment: Service Report (PDF)',
        ]);

        return "mailto:{$to}?subject=".rawurlencode("Service Report - {$report->dispatch_no}").'&body='.rawurlencode($body);
    }
}
