@php($tabs = ['payroll.index' => 'Monthly payroll', 'payroll.salaries' => 'Salaries and bank details', 'payroll.loans' => 'Loans and advances'])
<nav class="flex flex-wrap gap-2 text-sm" aria-label="Payroll">
    @foreach ($tabs as $route => $label)
        <a href="{{ route($route) }}" class="rounded-md px-3 py-1.5 {{ request()->routeIs($route) || (request()->routeIs('payroll.show') && $route === 'payroll.index') || (request()->routeIs('payroll.salary.*') && $route === 'payroll.salaries') ? 'bg-indigo-700 text-white' : 'bg-white text-gray-700 shadow-sm' }}">{{ $label }}</a>
    @endforeach
</nav>
