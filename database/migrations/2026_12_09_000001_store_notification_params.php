<?php

use App\Notifications\BalanceReminder;
use App\Notifications\NewAnnouncement;
use App\Notifications\NewExpense;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Notifications used to be saved as finished text in one language. They are now saved as a kind and
     * parameters and rendered when shown, so rebuild the parameters of the saved ones from their records
     * (or, for reminders, from the amounts in their text). One that cannot be rebuilt (its expense or
     * announcement is gone, or a reminder listing several apartments in an unexpected shape) keeps its text.
     */
    public function up(): void
    {
        DB::table('notifications')->orderBy('id')->each(function (object $row): void {
            $data = json_decode($row->data, true);

            if (! is_array($data) || isset($data['params'])) {
                return;
            }

            $params = match ($row->type) {
                NewAnnouncement::class => $this->announcementParams($data),
                NewExpense::class => $this->expenseParams($data),
                BalanceReminder::class => $this->balanceParams($data),
                default => null,
            };

            if ($params === null) {
                return;
            }

            unset($data['text']);
            $data['params'] = $params;

            DB::table('notifications')->where('id', $row->id)->update(['data' => json_encode($data, JSON_UNESCAPED_UNICODE)]);
        });
    }

    /** The old text cannot be rebuilt from the new shape, and it still works: nothing to undo. */
    public function down(): void {}

    /** @return array<string, mixed>|null */
    private function announcementParams(array $data): ?array
    {
        $title = DB::table('announcements')->where('id', $data['announcement_id'] ?? 0)->value('title');

        return $title === null ? null : ['title' => $title];
    }

    /** @return array<string, mixed>|null */
    private function expenseParams(array $data): ?array
    {
        $title = DB::table('expenses')->where('id', $data['expense_id'] ?? 0)->value('title');
        $number = DB::table('apartments')->where('id', $data['apartment_id'] ?? 0)->value('number');
        $cents = DB::table('charges')
            ->where('expense_id', $data['expense_id'] ?? 0)
            ->where('apartment_id', $data['apartment_id'] ?? 0)
            ->value('amount_cents');

        if ($title === null || $number === null || $cents === null) {
            return null;
        }

        return ['title' => $title, 'cents' => (int) $cents, 'apartment' => $number];
    }

    /** @return array<string, mixed>|null */
    private function balanceParams(array $data): ?array
    {
        $text = (string) ($data['text'] ?? '');

        // One apartment: "Your balance is $75.00" / "رصيدك المستحق ‎$75.00". Several: "... $170.00 (apartment B1: $50.00, ...)".
        if (preg_match_all('/(?:apartment|الشقة) ([^:]+): \x{200E}?\$([\d,]+)\.(\d{2})/u', $text, $lines, PREG_SET_ORDER) > 0) {
            return ['apartments' => array_map(fn (array $line): array => [
                'id' => null,
                'number' => $line[1],
                'cents' => (int) str_replace(',', '', $line[2]) * 100 + (int) $line[3],
            ], $lines)];
        }

        if (preg_match('/\$([\d,]+)\.(\d{2})/u', $text, $amount) !== 1) {
            return null;
        }

        $apartmentId = preg_match('#/apartments/(\d+)#', (string) ($data['url'] ?? ''), $id) === 1 ? (int) $id[1] : null;
        $number = $apartmentId === null ? null : DB::table('apartments')->where('id', $apartmentId)->value('number');

        return $number === null ? null : ['apartments' => [[
            'id' => $apartmentId,
            'number' => $number,
            'cents' => (int) str_replace(',', '', $amount[1]) * 100 + (int) $amount[2],
        ]]];
    }
};
