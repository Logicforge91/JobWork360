<?php

namespace App\Modules\Notifications\Application;

use App\Modules\Billing\Application\BillingService;
use App\Modules\Jobs\Application\JobService;
use App\Modules\Settlement\Application\SettlementService;
use Illuminate\Validation\ValidationException;

final class NotificationCatalog
{
    public const TRIGGERS = [
        'job_approved' => ['Job approved / published', 'job_order', 'event', true, 'job-01.getJob', null],
        'invoice_approved' => ['Vendor invoice approved', 'vendor_invoice', 'event', false, 'fin-01.getInvoice', null],
        'job_due' => ['Job upcoming / overdue', 'job_order', 'date', true, 'job-01.getJob', null],
        'invoice_due' => ['Outstanding payable due / overdue', 'vendor_invoice', 'date', false, 'fin-01.getInvoice', null],
        'job_approval' => ['Job approval escalation', 'job_order', 'hours', false, 'job-01.getJob', 'job-01.approveJob'],
        'invoice_approval' => ['Invoice approval escalation', 'vendor_invoice', 'hours', false, 'fin-01.getInvoice', 'fin-03.approveInvoice'],
    ];

    public const TOKENS = ['target_id', 'status', 'due_date', 'event'];

    public static function enabled(): bool
    {
        return (bool) config('notifications.enabled') && (bool) config('access.enabled');
    }

    public static function available(string $code): bool
    {
        if (! isset(self::TRIGGERS[$code])) {
            return false;
        }

        return self::TRIGGERS[$code][1] === 'job_order' ? JobService::enabled() : ($code === 'invoice_due' ? SettlementService::enabled() : BillingService::enabled());
    }

    public static function info(string $code): array
    {
        abort_unless(self::available($code), 404);

        return self::TRIGGERS[$code];
    }

    public static function validateText(string $text): void
    {
        // Text only; no PHP, Blade, custom HTML, expression evaluation or user-provided links.
        if (preg_match('/[<>\x00-\x08\x0B\x0C\x0E-\x1F]/u', $text)) {
            throw ValidationException::withMessages(['template' => 'Use plain text only.']);
        }
        $rest = preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', function ($m) {
            if (! in_array($m[1], self::TOKENS, true)) {
                throw ValidationException::withMessages(['template' => 'Unknown placeholder: '.$m[1]]);
            }

return '';
        }, $text);
        if (str_contains($rest, '{{') || str_contains($rest, '}}')) {
            throw ValidationException::withMessages(['template' => 'Invalid placeholder syntax.']);
        }
    }

    public static function render(string $text, array $data): string
    {
        self::validateText($text);

        return preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', fn ($m) => (string) ($data[$m[1]] ?? '—'), $text);
    }
}
