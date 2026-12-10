<x-page title="Download school data" width="max-w-3xl">
    <x-card title="Everything your school has in FigureEdu" subtitle="Your data belongs to your school. Take a full copy whenever you like.">
        <ul class="list-disc space-y-1 ps-5 text-sm text-gray-700">
            <li>One spreadsheet (CSV) per kind of record, {{ $tables }} in all, in one ZIP file: students, parents, staff, classes, scores and results, invoices and payments, expenses, attendance, payroll, inventory, messages and the audit log.</li>
            <li>It opens in Excel or Google Sheets. A README inside explains how the files link together.</li>
            <li>Passwords, login codes, PINs and security keys are never included.</li>
            <li>The download is recorded in the audit log. Keep the file safe: it holds children's personal details.</li>
        </ul>
        <form method="POST" action="{{ route('data-export.download') }}" class="mt-5">@csrf
            <x-primary-button>Download all data (ZIP)</x-primary-button>
        </form>
    </x-card>
</x-page>
