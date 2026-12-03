<?php

namespace App\Services;

use App\Models\Event;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WinnerHistory
{
    public const CATEGORY = "JSON_UNQUOTE(JSON_EXTRACT(d.prize_snapshot, '$.category'))";

    private const PAGE_SIZE = 6;

    public function __construct(private EventData $data) {}

    private function confirmed(Event $event): Builder
    {
        return DB::table('draw_results as r')->join('draw_sessions as d', 'd.id', '=', 'r.session_id')
            ->where('d.event_id', $event->id)->where('r.status', 'confirmed')->whereNotNull('r.revealed_at');
    }

    public function categories(Event $event): array
    {
        return $this->confirmed($event)
            ->selectRaw(self::CATEGORY.' AS category, COUNT(*) AS total')
            ->groupByRaw(self::CATEGORY)->orderBy('category')->get()->all();
    }

    public function page(Event $event, string $category, int $index): array
    {
        $query = $this->confirmed($event)->whereRaw(self::CATEGORY.' = ?', [$category]);
        $total = $query->count();
        $pageCount = (int) ceil($total / self::PAGE_SIZE);
        $entries = $index < $pageCount ? $query->orderByDesc('r.session_id')->orderBy('r.ordinal')
            ->forPage($index + 1, self::PAGE_SIZE)->get(['r.ticket_snapshot', 'd.prize_snapshot'])
            ->map(fn ($row) => [
                'ticket' => $row->ticket_snapshot,
                'prize' => json_decode($row->prize_snapshot, true, flags: JSON_THROW_ON_ERROR)['name'],
            ])->all() : [];

        return ['category' => $category, 'total' => $total, 'page_count' => $pageCount, 'entries' => $entries];
    }

    public function present(Event $event, string $category, int $index): void
    {
        $this->data->locked($event, function () use ($event, $category, $index) {
            $this->data->requireIdle($event);
            $page = $this->page($event, $category, $index);
            if (! $page['entries']) {
                throw ValidationException::withMessages(['category' => 'Halaman ini belum memiliki pemenang terkonfirmasi.']);
            }

            $this->data->changeStage($event, 'WinnerHistoryPresented', [
                'session_id' => null, 'selected_prize_id' => null, 'phase' => 'history',
                'history_category' => $category, 'page_index' => $index,
            ]);
            $this->data->audit($event, 'stage.present_history', 'stage_state', null, null, [
                'category' => $category, 'page_index' => $index,
            ]);
        });
    }
}
