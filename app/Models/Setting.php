<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Single-row company settings. */
class Setting extends Model
{
    protected $table = 'settings';

    protected $fillable = [
        'company_name', 'company_logo', 'company_address', 'company_phone', 'company_email',
        'company_website', 'tax_registration_number', 'currency', 'date_format', 'timezone',
    ];

    /** Get (creating if needed) the singleton settings row. */
    public static function current(): self
    {
        $row = static::query()->first();

        if (! $row) {
            $row = static::create(['currency' => 'PKR', 'date_format' => 'd M Y', 'timezone' => 'Asia/Karachi']);
        }

        return $row;
    }
}
