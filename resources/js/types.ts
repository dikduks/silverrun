export interface Operator { id: number; name: string; email: string; role: 'admin' | 'operator'; event_id: number; event_name: string }
export interface Settings {
    digit_count: number;
    animation_mode: 'sequential' | 'simultaneous';
    reveal_mode: 'together' | 'individual';
    stop_direction: 'left_to_right' | 'right_to_left';
    spin_duration: number;
    digit_delay: number;
    countdown: boolean;
    manual_stop: boolean;
    sound: boolean;
    volume: number;
    confetti: boolean;
    fireworks: boolean;
    allow_repeat: boolean;
    reduced_effects: boolean;
    auto_page: boolean;
    auto_advance: boolean;
    page_interval: number;
    page_size: number;
    effective_digit_delay?: number;
}
export interface PublicPrize { name: string; category: string; theme: 'normal' | 'special' | 'grand'; sponsor: string | null }
export interface Prize extends PublicPrize {
    id: number; prize_type_id: number; quantity: number; sort_order: number;
    is_active: number; category_active: number; available: number | string; confirmed: number | string; reserved: number | string;
}
export interface PrizeType { id: number; name: string; animation_theme: PublicPrize['theme']; is_active: number }
export interface Dashboard {
    total: number; exclusions: number; won: number; eligible: number; settings: Settings;
    event: { id: number; name: string; event_date: string; venue: string };
    session_id: number | null; batch_id: number | null; active: boolean; selected_prize_id: number | null; prizes: Prize[]; revision: number;
}
export interface BatchItem {
    session_id: number; result_id: number; prize: PublicPrize; ticket: string | null; spin_number?: string;
    status: ResultStatus; reason: string | null; spin_at: string; reveal_at: string;
    replacement_for_result_id: number | null; replaceable: boolean;
}
export interface BatchDraw { id: number | null; items: BatchItem[]; all_revealed: boolean; server_time?: string }
export type ResultStatus = 'pending' | 'confirmed' | 'rejected';
export interface DrawResult { id: number; ordinal: number; ticket: string | null; status: ResultStatus; shown: boolean; reason: string | null }
export interface DrawSession {
    session_id: number; status: 'spinning' | 'awaiting_confirmation' | 'completed'; winner_count: number; prize: PublicPrize;
    settings_snapshot: Settings; stage_session: number | null; page_index: number; page_count: number; stopped: boolean;
    results: DrawResult[]; replaceable_ids: number[]; revision: number;
}
export interface StageSnapshot {
    event_id: number; event_name: string; event_date: string; session_id: number | null; page_index: number;
    page_count: number; phase: 'idle' | 'prize' | 'countdown' | 'spinning' | 'winner' | 'history' | 'award' | 'batch'; revision: number;
    server_time: string; spin_at?: string; reveal_at?: string; stopped?: boolean; settings: Settings | null;
    numbers: string[]; prize: PublicPrize | null;
    history?: { category: string; total: number; entries: { ticket: string; prize: string }[] };
    award?: { id: number; title: string; entries: { label: string; bib: string; name?: string | null }[] };
    batch?: BatchDraw;
}
export interface Page<T> { data: T[]; current_page: number; last_page: number; total: number }
export interface Participant { id: number; ticket_number: string; name: string | null; category: string | null; is_active: number; excluded: number | null }
export interface Exclusion { id: number; ticket_number: string; reason: string; is_active: number }
export interface HistoryRow {
    id: number; session_id: number; date: string; category: string; prize: string; ticket: string | null;
    status: ResultStatus; operator: string; reason: string | null; replacement_for_result_id: number | null; replaceable: boolean;
}
