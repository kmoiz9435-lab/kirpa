<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreJournalEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'entry_date' => ['required', 'date', 'date_format:Y-m-d'],
            'description' => ['required', 'string', 'max:200'],
            'reference' => ['nullable', 'string', 'max:80'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.chart_account_id' => ['required', 'integer', 'exists:chart_of_accounts,id'],
            'lines.*.debit' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'lines.*.credit' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'lines.*.description' => ['nullable', 'string', 'max:200'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $debit = 0.0;
            $credit = 0.0;

            foreach ($this->input('lines', []) as $line) {
                $d = (float) ($line['debit'] ?? 0);
                $c = (float) ($line['credit'] ?? 0);
                if ($d > 0 && $c > 0) {
                    $validator->errors()->add('lines', 'A line cannot be both a debit and a credit.');
                }
                $debit += $d;
                $credit += $c;
            }

            if (abs($debit - $credit) > 0.01) {
                $validator->errors()->add('lines', 'Total debits must equal total credits.');
            }
        }];
    }
}
