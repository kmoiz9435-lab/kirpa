{{-- Step 12 — shared company header for invoices, receipts, vouchers & printable reports. --}}
@php
    $company = app(\App\Services\CompanyService::class);
@endphp

<div class="invoice-brand">
    <div class="invoice-brand-mark" aria-hidden="true">
        @if ($company->logoUrl())
            <img src="{{ $company->logoUrl() }}" alt="{{ $company->name() }}" style="max-width:100%;max-height:100%;object-fit:contain;">
        @else
            {{ strtoupper(substr($company->name(), 0, 2)) }}
        @endif
    </div>
    <div>
        <h1>{{ $company->name() }}</h1>
        @if ($company->address())<p>{{ $company->address() }}</p>@endif
        @if ($company->phone())<p>Phone: {{ $company->phone() }}</p>@endif
        @if ($company->email())<p>Email: {{ $company->email() }}</p>@endif
        @if ($company->website())<p>{{ $company->website() }}</p>@endif
        @if ($company->taxRegistrationNumber())<p>Tax / Reg No: {{ $company->taxRegistrationNumber() }}</p>@endif
    </div>
</div>
