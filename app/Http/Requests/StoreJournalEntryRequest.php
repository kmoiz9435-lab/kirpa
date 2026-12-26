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
            'lines.*.chart_account_id' => ['nullable', 'integer', 'exists:chart_of_accounts,id'],
            'lines.*.party_id' => ['nullable', 'integer', 'exists:parties,id'],
            'lines.*.broker_id' => ['nullable', 'integer', 'exists:brokers,id'],
            'lines.*.target' => ['nullable', 'string', 'max:40'],
            'lines.*.debit' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'lines.*.credit' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'lines.*.description' => ['nullable', 'string', 'max:200'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $lines = $this->input('lines');
        if (! is_array($lines)) {
            return;
        }

        $normalized = [];
        foreach ($lines as $idx => $line) {
            if (! is_array($line)) {
                continue;
            }
            $target = (string) ($line['target'] ?? '');
            if (str_starts_with($target, 'account:')) {
                $line['chart_account_id'] = (int) substr($target, 8);
                $line['party_id'] = null;
            } elseif (str_starts_with($target, 'party:')) {
                $line['party_id'] = (int) substr($target, 6);
                $line['chart_account_id'] = null;
                $line['broker_id'] = null;
            } elseif (str_starts_with($target, 'broker:')) {
                $line['broker_id'] = (int) substr($target, 7);
                $line['party_id'] = null;
                $line['chart_account_id'] = null;
            }
            $normalized[$idx] = $line;
        }

        $this->merge(['lines' => $normalized]);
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
