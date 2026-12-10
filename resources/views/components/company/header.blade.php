{{-- Step 12 — shared company header for invoices, receipts, vouchers & printable reports. --}}
@php
    $company = app(\App\Services\CompanyService::class);
@endphp

<div class="invoice-brand">
    @if ($company->logoUrl())
        <img src="{{ $company->logoUrl() }}" alt="{{ $company->name() }}" style="max-height:58px;max-width:160px;object-fit:contain;display:block;flex-shrink:0;">
    @else
        <div class="invoice-brand-mark" aria-hidden="true">
            {{ strtoupper(substr($company->name(), 0, 2)) }}
        </div>
    @endif
    <div>
        <h1>{{ $company->name() }}</h1>
        @if ($company->address())<p>{{ $company->address() }}</p>@endif
        @if ($company->phone())<p>Phone: {{ $company->phone() }}</p>@endif
        @if ($company->email())<p>Email: {{ $company->email() }}</p>@endif
        @if ($company->website())<p>{{ $company->website() }}</p>@endif
        @if ($company->taxRegistrationNumber())<p>Tax / Reg No: {{ $company->taxRegistrationNumber() }}</p>@endif
    </div>
</div>
