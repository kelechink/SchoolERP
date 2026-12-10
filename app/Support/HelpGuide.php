<?php

namespace App\Support;

/** The FigureEdu help guide the out-of-hours support assistant answers from. */
class HelpGuide
{
    public const ARTICLES = [
        'login' => ['title' => 'Cannot log in', 'body' => 'Staff: use "Forgot your password?" on the school login page; the link opens on your school\'s own web address. If an account is locked or the email is wrong, a proprietor or admin officer can fix it under Users. Parents sign in with their phone number and a 6-digit code; after five wrong codes the number is locked for 15 minutes, and at most 3 codes are sent per 15 minutes.'],
        'payments' => ['title' => 'Payment not showing', 'body' => 'Online payments post automatically when Paystack confirms them, usually within a minute. A payment that has not posted is picked up by the nightly reconciliation at 6am. Bank transfers and cash must be recorded under Fees > student > Record payment; amounts above the school\'s threshold need a second approver before they count.'],
        'results' => ['title' => 'Results', 'body' => 'Teachers enter scores under Results; the class teacher adds comments; the principal approves and the principal or proprietor publishes each class. Published results lock; reopening needs results.override and is logged. Parents only see results once published and, depending on the school\'s fee-clearance rule, once fees are cleared.'],
        'fees' => ['title' => 'Fees setup', 'body' => 'Set fee items, then the fee structure per class for the term under Fees > Structure, and generate invoices. Instalments and discounts are set per invoice. The debtors list and reminders use open invoices.'],
        'messages' => ['title' => 'Messages and WhatsApp', 'body' => 'Messages go by WhatsApp with SMS as the fallback. Nothing is sent during quiet hours (it waits until they end), and parents who replied STOP get no reminders. Check Communication for each message\'s status and error.'],
        'training' => ['title' => 'How-to', 'body' => 'Every main page has a guided tour under the ? menu at the top. Your Figuraid contact can also run training during the monthly visit.'],
        'data' => ['title' => 'Imports and corrections', 'body' => 'Students and staff can be imported from Excel under Import, using the template provided. Rows with problems are listed with the reason and nothing is half-imported.'],
    ];

    public static function for(string $category): array
    {
        return self::ARTICLES[$category] ?? self::ARTICLES['training'];
    }
}
