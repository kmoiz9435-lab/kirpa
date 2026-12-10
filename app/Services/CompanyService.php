<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Storage;

/** Reads singleton company settings for invoices, prints and reports. */
class CompanyService
{
    private ?Setting $cached = null;

    public function current(): Setting
    {
        return $this->cached ??= Setting::current();
    }

    public function name(): string
    {
        return $this->current()->company_name ?: 'SINDH SHAHBAZ INDUSTRIES';
    }

    public function currency(): string { return $this->current()->currency ?: 'PKR'; }
    public function dateFormat(): string { return $this->current()->date_format ?: 'd M Y'; }
    public function timezone(): string { return $this->current()->timezone ?: 'Asia/Karachi'; }
    public function address(): ?string { return $this->current()->company_address ?: 'Plot No# F-10 Near Labour Colony SITE area Hyderabad.'; }
    public function phone(): ?string { return $this->current()->company_phone; }
    public function email(): ?string { return $this->current()->company_email; }
    public function website(): ?string { return $this->current()->company_website; }
    public function taxRegistrationNumber(): ?string { return $this->current()->tax_registration_number; }

    public function logoUrl(): ?string
    {
        $logo = $this->current()->company_logo;

        if (! $logo) return null;

        $disk = Storage::disk(config('products.image_disk', 'public'));

        if (! $disk->exists($logo)) {
            return null;
        }

        $contents = $disk->get($logo);
        if ($contents !== null) {
            $mime = $disk->mimeType($logo) ?: 'image/png';
            return 'data:'.$mime.';base64,'.base64_encode($contents);
        }

        return $disk->url($logo);
    }

    /** Money formatting using company currency label. */
    public function money(float $amount): string
    {
        return $this->currency().' '.number_format($amount, 2);
    }
}
