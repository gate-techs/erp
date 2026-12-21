<?php

namespace Modules\Nursery\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * الفعاليات: events + event_translations, linked to branches (branch_event),
 * classrooms (classroom_event) and registered students (event_students).
 */
class EventService
{
    public function __construct(
        protected StudentService $studentService
    ) {}

    /**
     * @param array<string, mixed> $filters
     */
    public function query(array $filters = []): \Illuminate\Database\Query\Builder
    {
        $locale = app()->getLocale();
        $fallback = $locale === 'ar' ? 'en' : 'ar';
        $tr = fn (string $table, string $fk, string $col, string $outer) => DB::table($table)
            ->whereColumn("{$table}.{$fk}", $outer)
            ->whereIn("{$table}.locale", [$locale, $fallback])
            ->orderByRaw("FIELD({$table}.locale, ?, ?)", [$locale, $fallback])
            ->limit(1)->select("{$table}.{$col}");

        $q = DB::table('events')
            ->whereNull('events.deleted_at')
            ->select('events.*')
            ->selectSub($tr('event_translations', 'event_id', 'title', 'events.id'), 'title')
            ->selectSub($tr('setting_translations', 'setting_id', 'title', 'events.event_type_id'), 'type_name')
            ->selectSub(DB::table('event_students')->whereColumn('event_id', 'events.id')->whereNull('deleted_at')->selectRaw('COUNT(*)'), 'students_count')
            ->selectSub(DB::table('event_students')->whereColumn('event_id', 'events.id')->whereNull('deleted_at')->where('approved', 1)->selectRaw('COUNT(*)'), 'approved_count');

        if (! empty($filters['nursery_id'])) {
            $q->where('events.nursery_id', (int) $filters['nursery_id']);
        }
        if (isset($filters['status']) && $filters['status'] !== '') {
            $q->where('events.status', (int) $filters['status']);
        }
        if (! empty($filters['date_from'])) {
            $q->whereDate('events.to', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $q->whereDate('events.from', '<=', $filters['date_to']);
        }

        return $q;
    }

    public function find(int $id): ?object
    {
        return $this->query()->where('events.id', $id)->first();
    }

    /**
     * Branch / classroom names per event, keyed by event id.
     *
     * @param array<int, int> $eventIds
     * @return array{branches: Collection, classrooms: Collection}
     */
    public function links(array $eventIds): array
    {
        $locale = app()->getLocale();

        return [
            'branches' => DB::table('branch_event')->whereIn('event_id', $eventIds)
                ->leftJoin('nursery_branch_translations as t', fn ($j) => $j->on('t.nursery_branch_id', '=', 'branch_event.branch_id')->where('t.locale', $locale))
                ->get(['branch_event.event_id', 'branch_event.branch_id as id', 't.name'])->groupBy('event_id'),
            'classrooms' => DB::table('classroom_event')->whereIn('event_id', $eventIds)
                ->leftJoin('classroom_translations as t', fn ($j) => $j->on('t.classroom_id', '=', 'classroom_event.classroom_id')->where('t.locale', $locale))
                ->get(['classroom_event.event_id', 'classroom_event.classroom_id as id', 't.title as name'])->groupBy('event_id'),
        ];
    }

    /**
     * Event types live in the `settings` tree: children of the row with slug "event_types".
     */
    public function eventTypes(): Collection
    {
        $locale = app()->getLocale();
        $parentId = $this->eventTypesParentId();
        if (! $parentId) {
            return collect();
        }

        return DB::table('settings')
            ->where('settings.parent_id', $parentId)
            ->where('settings.status', 1)
            ->whereNull('settings.deleted_at')
            ->leftJoin('setting_translations as t', fn ($j) => $j->on('t.setting_id', '=', 'settings.id')->where('t.locale', $locale))
            ->orderBy('settings.sort')->orderBy('settings.id')
            ->get(['settings.id', 't.title as name']);
    }

    public function eventTypesParentId(): ?int
    {
        $id = DB::table('settings')->where('slug', 'event_types')->whereNull('parent_id')->whereNull('deleted_at')->value('id');

        return $id ? (int) $id : null;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function save(?int $id, array $data, int $userId): int
    {
        return DB::transaction(function () use ($id, $data, $userId) {
            $row = [
                'event_type_id' => (int) $data['event_type_id'],
                'nursery_id'    => (int) $data['nursery_id'],
                'price'         => round((float) ($data['price'] ?? 0), 3),
                'from'          => $data['from'],
                'to'            => $data['to'],
                'status'        => (int) ($data['status'] ?? 1),
                'updated_by'    => $userId,
                'updated_at'    => now(),
            ];

            $current = $id ? DB::table('events')->where('id', $id)->value('attachment') : null;
            if (($data['attachment'] ?? null) instanceof UploadedFile) {
                $row['attachment'] = $data['attachment']->store('events', 'public');
                if ($current) {
                    Storage::disk('public')->delete($current);
                }
            } elseif (! empty($data['remove_attachment']) && $current) {
                Storage::disk('public')->delete($current);
                $row['attachment'] = null;
            }

            if ($id) {
                DB::table('events')->where('id', $id)->update($row);
            } else {
                $id = DB::table('events')->insertGetId($row + [
                    'user_id' => $userId, 'created_by' => $userId, 'created_at' => now(),
                ]);
            }

            foreach (['ar', 'en'] as $locale) {
                DB::table('event_translations')->updateOrInsert(
                    ['event_id' => $id, 'locale' => $locale],
                    ['title' => trim($data["title_{$locale}"]), 'body' => $data["body_{$locale}"] ?? null, 'updated_at' => now()]
                );
            }

            $this->sync('branch_event', 'branch_id', $id, $data['branch_ids'] ?? []);
            $this->sync('classroom_event', 'classroom_id', $id, $data['classroom_ids'] ?? []);

            return $id;
        });
    }

    public function delete(int $id, int $userId): void
    {
        DB::table('events')->where('id', $id)->update(['deleted_at' => now(), 'deleted_by' => $userId]);
    }

    public function toggleStatus(int $id): void
    {
        DB::table('events')->where('id', $id)->update(['status' => DB::raw('1 - status'), 'updated_at' => now()]);
    }

    public function translations(int $id): Collection
    {
        return DB::table('event_translations')->where('event_id', $id)->get()->keyBy('locale');
    }

    /**
     * Registered students with their approval/payment state.
     */
    public function students(int $eventId): Collection
    {
        $locale = app()->getLocale();

        return DB::table('event_students')->where('event_students.event_id', $eventId)->whereNull('event_students.deleted_at')
            ->leftJoin('student_translations as t', fn ($j) => $j->on('t.student_id', '=', 'event_students.student_id')->where('t.locale', $locale))
            ->leftJoin('students as s', 's.id', '=', 'event_students.student_id')
            ->leftJoin('users as p', 'p.id', '=', 's.parent_id')
            ->orderBy('event_students.id')
            ->get(['event_students.id', 'event_students.student_id', 't.student_name', 'p.name as parent_name',
                'event_students.approved', 'event_students.is_paid', 'event_students.amount']);
    }

    public function setApproval(int $eventId, int $registrationId, bool $approved): void
    {
        DB::table('event_students')->where('event_id', $eventId)->where('id', $registrationId)
            ->update(['approved' => $approved ? 1 : 0, 'updated_at' => now()]);
    }

    /**
     * @param array<int, mixed> $ids
     */
    protected function sync(string $table, string $column, int $eventId, array $ids): void
    {
        $ids = collect($ids)->filter()->map(fn ($v) => (int) $v)->unique()->values();
        DB::table($table)->where('event_id', $eventId)->whereNotIn($column, $ids)->delete();
        $existing = DB::table($table)->where('event_id', $eventId)->pluck($column);
        $ids->diff($existing)->each(fn ($id) => DB::table($table)->insert([
            'event_id' => $eventId, $column => $id, 'created_at' => now(), 'updated_at' => now(),
        ]));
    }
}
