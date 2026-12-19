<?php

namespace App\Services;

use App\Models\Purchase;
use App\Models\Sale;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Computes invoice payment schedules (credit_days <-> due_date) and builds
 * live payable/receivable due reminders from confirmed unpaid/partial bills.
 */
class PaymentReminderService
{
    public static function resolveSchedule(string $invoiceDate, mixed $creditDays, mixed $dueDate): array
    {
        $baseDate = Carbon::parse($invoiceDate)->startOfDay();
        $hasDays = $creditDays !== null && $creditDays !== '';
        $hasDue = $dueDate !== null && trim((string) $dueDate) !== '';

        if ($hasDue && ! $hasDays) {
            $due = Carbon::parse((string) $dueDate)->startOfDay();
            return [
                'credit_days' => max(0, (int) $baseDate->diffInDays($due, false)),
                'due_date' => $due->toDateString(),
            ];
        }

        if ($hasDays) {
            $days = max(0, (int) $creditDays);
            $due = $hasDue
                ? Carbon::parse((string) $dueDate)->startOfDay()
                : $baseDate->copy()->addDays($days);

            return [
                'credit_days' => $days,
                'due_date' => $due->toDateString(),
            ];
        }

        return [
            'credit_days' => null,
            'due_date' => null,
        ];
    }

    public static function describeDueState(Purchase|Sale $invoice): ?array
    {
        if (! $invoice->due_date || $invoice->status !== 'confirmed' || (float) $invoice->due_amount <= 0) {
            return null;
        }

        $today = now()->startOfDay();
        $due = $invoice->due_date->copy()->startOfDay();
        $diff = (int) $today->diffInDays($due, false);

        if ($diff < 0) {
            return [
                'status' => 'overdue',
                'badge' => 'Overdue '.abs($diff).'d',
                'days_diff' => $diff,
            ];
        }

        if ($diff === 0) {
            return [
                'status' => 'due_today',
                'badge' => 'Due Today',
                'days_diff' => 0,
            ];
        }

        return [
            'status' => 'upcoming',
            'badge' => 'Due in '.$diff.'d',
            'days_diff' => $diff,
        ];
    }

    public function dueReminders(int $lookaheadDays = 7, ?int $limit = 15): array
    {
        $empty = [
            'items' => collect(),
            'total_count' => 0,
            'overdue_count' => 0,
            'due_today_count' => 0,
            'upcoming_count' => 0,
            'urgent_count' => 0,
            'payable_total' => 0.0,
            'receivable_total' => 0.0,
            'urgent_summary' => null,
        ];

        $hasPurchases = Schema::hasTable('purchases') && Schema::hasColumn('purchases', 'due_date');
        $hasSales = Schema::hasTable('sales') && Schema::hasColumn('sales', 'due_date');

        if (! $hasPurchases && ! $hasSales) {
            return $empty;
        }

        $today = now()->startOfDay();
        $horizon = $today->copy()->addDays(max(0, $lookaheadDays))->toDateString();

        $all = collect();
        if ($hasPurchases) {
            $all = $all->concat($this->collectDue(Purchase::class, 'payable', $horizon, $today));
        }
        if ($hasSales) {
            $all = $all->concat($this->collectDue(Sale::class, 'receivable', $horizon, $today));
        }

        if ($all->isEmpty()) {
            return $empty;
        }

        $sorted = $all->sort(function (array $a, array $b) {
            $dateCmp = strcmp($a['due_date'], $b['due_date']);
            if ($dateCmp !== 0) {
                return $dateCmp;
            }
            return $b['due_amount'] <=> $a['due_amount'];
        })->values();

        $overdueCount = $sorted->where('status', 'overdue')->count();
        $dueTodayCount = $sorted->where('status', 'due_today')->count();
        $upcomingCount = $sorted->where('status', 'upcoming')->count();
        $urgentCount = $overdueCount + $dueTodayCount;

        $firstUrgent = $sorted->first(fn (array $item) => $item['status'] !== 'upcoming');
        $urgentSummary = $firstUrgent
            ? [
                'key' => $urgentCount.'|'.$sorted->count().'|'.$firstUrgent['invoice_number'].'|'.$firstUrgent['due_amount'],
                'message' => $urgentCount === 1
                    ? 'Payment reminder: '.$firstUrgent['headline'].' ('.$firstUrgent['badge'].')'
                    : 'Payment reminders: '.$urgentCount.' due/overdue — '.$firstUrgent['headline'],
            ]
            : null;

        return [
            'items' => $limit !== null ? $sorted->take($limit)->values() : $sorted,
            'total_count' => $sorted->count(),
            'overdue_count' => $overdueCount,
            'due_today_count' => $dueTodayCount,
            'upcoming_count' => $upcomingCount,
            'urgent_count' => $urgentCount,
            'payable_total' => round((float) $sorted->where('type', 'payable')->sum('due_amount'), 2),
            'receivable_total' => round((float) $sorted->where('type', 'receivable')->sum('due_amount'), 2),
            'urgent_summary' => $urgentSummary,
        ];
    }

    private function collectDue(string $modelClass, string $type, string $horizon, Carbon $today): Collection
    {
        return $modelClass::query()
            ->with('party:id,party_name,party_code')
            ->where('status', 'confirmed')
            ->where('payment_status', '!=', 'paid')
            ->where('due_amount', '>', 0)
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<=', $horizon)
            ->orderBy('due_date')
            ->get()
            ->map(function ($record) use ($type, $today) {
                $dueDate = $record->due_date->copy()->startOfDay();
                $diff = (int) $today->diffInDays($dueDate, false);
                $status = $diff < 0 ? 'overdue' : ($diff === 0 ? 'due_today' : 'upcoming');
                $badge = $diff < 0 ? 'Overdue '.abs($diff).'d' : ($diff === 0 ? 'Due Today' : 'Due in '.$diff.'d');
                $dueAmount = round((float) $record->due_amount, 2);
                $partyName = $record->party?->party_name ?? '—';
                $headline = $type === 'payable'
                    ? 'Pay '.number_format($dueAmount, 2).' to '.$partyName.' ('.$record->invoice_number.')'
                    : 'Collect '.number_format($dueAmount, 2).' from '.$partyName.' ('.$record->invoice_number.')';

                return [
                    'type' => $type,
                    'id' => $record->id,
                    'invoice_number' => $record->invoice_number,
                    'party_id' => $record->party_id,
                    'party_name' => $partyName,
                    'due_amount' => $dueAmount,
                    'due_date' => $dueDate->toDateString(),
                    'due_date_label' => $dueDate->format('d M Y'),
                    'credit_days' => $record->credit_days,
                    'days_diff' => $diff,
                    'status' => $status,
                    'badge' => $badge,
                    'headline' => $headline,
                    'invoice_url' => route($type === 'payable' ? 'purchases.show' : 'sales.show', $record),
                    'action_url' => route(
                        $type === 'payable' ? 'payments.outgoing.create' : 'payments.receipts.create',
                        ['party_id' => $record->party_id, 'amount' => number_format($dueAmount, 2, '.', '')]
                    ),
                    'action_label' => $type === 'payable' ? 'Pay now' : 'Receive',
                ];
            });
    }
}
