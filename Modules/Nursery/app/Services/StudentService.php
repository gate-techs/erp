<?php

namespace Modules\Nursery\Services;

use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Nursery\Models\Student;
use Modules\Nursery\Models\StudentDocument;
use Modules\Nursery\Models\StudentDocumentType;

class StudentService
{
    /** Disease flags on student_health_information => translation key. */
    public const DISEASES = [
        'diabetes'       => 'Diabetes',
        'epilepsy'       => 'Epilepsy',
        'asthma'         => 'Asthma',
        'blood_disease'  => 'Blood Disease',
        'allergies'      => 'Allergies',
        'kidney_disease' => 'Kidney Disease',
        'heart_disease'  => 'Heart Disease',
        'other'          => 'Other',
    ];

    public const STATUS_APPROVED = 1;
    public const STATUS_PENDING = 2;

    public function __construct(
        protected ParentService $parentService
    ) {}

    /**
     * Students list query with every display column resolved through sub-selects.
     *
     * @param array<string, mixed> $filters
     */
    public function getFilteredQuery(array $filters = []): Builder
    {
        $locale = app()->getLocale();
        $fallback = $locale === 'ar' ? 'en' : 'ar';
        $today = now()->toDateString();
        $requiredDocs = max(1, $this->requiredDocumentTypes()->count());

        $translated = fn (string $table, string $fk, string $column, string $outer) => DB::table($table)
            ->whereColumn("{$table}.{$fk}", $outer)
            ->whereIn("{$table}.locale", [$locale, $fallback])
            ->orderByRaw("FIELD({$table}.locale, ?, ?)", [$locale, $fallback])
            ->limit(1)
            ->select("{$table}.{$column}");

        $query = Student::query()
            ->select('students.*')
            ->selectSub($translated('student_translations', 'student_id', 'student_name', 'students.id'), 'student_name')
            ->selectSub($translated('classroom_translations', 'classroom_id', 'title', 'students.classroom_id'), 'classroom_name')
            ->selectSub($translated('stage_translations', 'stage_id', 'title', 'students.stage_id'), 'stage_name')
            ->selectSub($translated('semester_translations', 'semester_id', 'title', 'students.semester_id'), 'semester_name')
            ->selectSub(DB::table('users as p')->whereColumn('p.id', 'students.parent_id')->select('p.name'), 'parent_name')
            ->selectSub(DB::table('users as p')->whereColumn('p.id', 'students.parent_id')->select('p.avatar'), 'parent_avatar')
            ->selectSub(DB::table('users as c')->whereColumn('c.id', 'students.created_by')->select('c.name'), 'creator_name')
            ->selectSub(
                DB::table('student_attendances')->whereColumn('student_attendances.student_id', 'students.id')
                    ->whereDate('student_attendances.date', $today)->whereNull('student_attendances.deleted_by')
                    ->orderByDesc('student_attendances.id')->limit(1)->select('student_attendances.status'),
                'today_attendance'
            )
            ->selectSub(
                DB::table('student_documents')->whereColumn('student_documents.student_id', 'students.id')
                    ->whereIn('student_documents.document_type_id', $this->requiredDocumentTypes()->pluck('id'))
                    ->selectRaw('ROUND(COUNT(*) * 100 / ' . $requiredDocs . ')'),
                'documents_percent'
            )
            ->selectSub(
                DB::table('student_documents')->whereColumn('student_documents.student_id', 'students.id')->selectRaw('COUNT(*)'),
                'documents_count'
            );

        foreach (['nursery_id', 'branch_id', 'parent_id', 'classroom_id', 'stage_id', 'semester_id'] as $key) {
            if (! empty($filters[$key])) {
                $query->where("students.{$key}", (int) $filters[$key]);
            }
        }
        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('students.status', (int) $filters['status']);
        }
        if (! empty($filters['disease']) && array_key_exists($filters['disease'], self::DISEASES)) {
            $column = $filters['disease'];
            $query->whereExists(fn ($q) => $q->from('student_health_information')
                ->whereColumn('student_health_information.student_id', 'students.id')
                ->where("student_health_information.{$column}", 1));
        }

        return $query;
    }

    public function applySearch(Builder $query, string $search): void
    {
        $query->where(function ($w) use ($search) {
            $w->whereExists(fn ($q) => $q->from('student_translations')
                    ->whereColumn('student_translations.student_id', 'students.id')
                    ->where(fn ($x) => $x->where('student_name', 'like', "%{$search}%")
                        ->orWhere('father_name', 'like', "%{$search}%")
                        ->orWhere('mother_name', 'like', "%{$search}%")))
                ->orWhere('students.civil_id', 'like', "%{$search}%")
                ->orWhereExists(fn ($q) => $q->from('users')->whereColumn('users.id', 'students.parent_id')
                    ->where(fn ($x) => $x->where('users.name', 'like', "%{$search}%")->orWhere('users.mobile', 'like', "%{$search}%")));
            if (ctype_digit($search)) {
                $w->orWhere('students.id', (int) $search);
            }
        });
    }

    public function find(int $id): ?Student
    {
        return $this->getFilteredQuery()->where('students.id', $id)->first();
    }

    /**
     * Lookup lists for filters and forms.
     *
     * @return array<string, Collection>
     */
    public function lookups(): array
    {
        $locale = app()->getLocale();
        $titles = fn (string $table, string $translations, string $fk) => DB::table($table)
            ->whereNull("{$table}.deleted_at")
            ->leftJoin($translations, function ($j) use ($table, $translations, $fk, $locale) {
                $j->on("{$translations}.{$fk}", '=', "{$table}.id")->where("{$translations}.locale", $locale);
            })
            ->orderBy("{$table}.sort")
            ->get(["{$table}.id", "{$table}.nursery_id", "{$translations}.title as name"]);

        $parentRoleId = $this->parentService->parentRoleId();

        return [
            'nurseries'  => $this->parentService->getNurseries(),
            'branches'   => $this->parentService->getBranches(),
            'classrooms' => $titles('classrooms', 'classroom_translations', 'classroom_id'),
            'stages'     => $titles('stages', 'stage_translations', 'stage_id'),
            'semesters'  => $titles('semesters', 'semester_translations', 'semester_id'),
            'parents'    => DB::table('users')->whereNull('deleted_at')
                ->whereExists(fn ($q) => $q->from('model_has_roles')->whereColumn('model_has_roles.model_id', 'users.id')
                    ->where('model_has_roles.role_id', $parentRoleId))
                ->orderBy('name')->get(['id', 'name', 'nursery_id']),
        ];
    }

    /**
     * Partial edit: placement, guardian, name and status.
     *
     * @param array<string, mixed> $data
     */
    public function quickUpdate(Student $student, array $data, int $userId): void
    {
        DB::transaction(function () use ($student, $data, $userId) {
            Student::whereKey($student->id)->update([
                'nursery_id'   => (int) $data['nursery_id'],
                'branch_id'    => (int) $data['branch_id'],
                'parent_id'    => (int) $data['parent_id'],
                'stage_id'     => $data['stage_id'] ?: null,
                'classroom_id' => $data['classroom_id'] ?: null,
                'semester_id'  => $data['semester_id'] ?: null,
                'status'       => (int) $data['status'],
                'updated_by'   => $userId,
                'updated_at'   => now(),
            ]);

            foreach (['ar' => 'student_name_ar', 'en' => 'student_name_en'] as $locale => $field) {
                if (! empty($data[$field])) {
                    DB::table('student_translations')->updateOrInsert(
                        ['student_id' => $student->id, 'locale' => $locale],
                        ['student_name' => trim($data[$field]), 'updated_at' => now()]
                    );
                }
            }
        });
    }

    public function translations(int $studentId): Collection
    {
        return DB::table('student_translations')->where('student_id', $studentId)->get()->keyBy('locale');
    }

    public function delete(Student $student, int $userId): void
    {
        Student::whereKey($student->id)->update(['deleted_by' => $userId, 'deleted_at' => now()]);
    }

    /**
     * Mark today's attendance (1 = present, 0 = absent).
     */
    public function setAttendance(Student $student, int $status, int $userId): void
    {
        $today = now()->toDateString();
        $existing = DB::table('student_attendances')
            ->where('student_id', $student->id)->whereDate('date', $today)->whereNull('deleted_by')
            ->orderByDesc('id')->first();

        if ($existing) {
            DB::table('student_attendances')->where('id', $existing->id)
                ->update(['status' => $status, 'updated_by' => $userId, 'updated_at' => now()]);

            return;
        }

        DB::table('student_attendances')->insert([
            'student_id'   => $student->id,
            'classroom_id' => $student->classroom_id,
            'date'         => $today,
            'status'       => $status,
            'approved'     => 0,
            'created_by'   => $userId,
            'updated_by'   => $userId,
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);
    }

    // ------------------------------------------------------------------
    // Documents (المرفقات)
    // ------------------------------------------------------------------

    public function requiredDocumentTypes(): Collection
    {
        static $cache = null;

        return $cache ??= StudentDocumentType::where('status', 1)->where('is_required', 1)->orderBy('sort')->get();
    }

    /**
     * Every active document type with the student's upload (if any).
     */
    public function documentsFor(int $studentId): Collection
    {
        $docs = StudentDocument::where('student_id', $studentId)->get()->keyBy('document_type_id');

        return StudentDocumentType::where('status', 1)->orderBy('sort')->get()
            ->map(fn (StudentDocumentType $type) => ['type' => $type, 'document' => $docs->get($type->id)]);
    }

    public function uploadDocument(int $studentId, int $typeId, UploadedFile $file, int $userId): StudentDocument
    {
        StudentDocumentType::findOrFail($typeId);
        $existing = StudentDocument::where('student_id', $studentId)->where('document_type_id', $typeId)->first();
        $path = $file->store("students/{$studentId}/documents", 'public');

        if ($existing) {
            Storage::disk('public')->delete($existing->file_path);
            $existing->update([
                'file_path' => $path, 'original_name' => $file->getClientOriginalName(), 'status' => StudentDocument::PENDING,
                'rejection_reason' => null, 'reviewed_by' => null, 'reviewed_at' => null,
            ]);

            return $existing;
        }

        return StudentDocument::create([
            'student_id' => $studentId, 'document_type_id' => $typeId, 'file_path' => $path,
            'original_name' => $file->getClientOriginalName(), 'status' => StudentDocument::PENDING, 'created_by' => $userId,
        ]);
    }

    public function reviewDocument(StudentDocument $doc, string $status, ?string $reason, int $userId): void
    {
        if (! in_array($status, [StudentDocument::APPROVED, StudentDocument::REJECTED], true)) {
            throw new Exception(__('Invalid status.'));
        }

        $doc->update([
            'status' => $status,
            'rejection_reason' => $status === StudentDocument::REJECTED ? $reason : null,
            'reviewed_by' => $userId,
            'reviewed_at' => now(),
        ]);
    }

    public function deleteDocument(StudentDocument $doc): void
    {
        Storage::disk('public')->delete($doc->file_path);
        $doc->delete();
    }

    /**
     * Health flags that are set for the student.
     *
     * @return array<int, array{name: string, medicine: ?string}>
     */
    public function diseasesFor(int $studentId): array
    {
        $row = DB::table('student_health_information')->where('student_id', $studentId)->first();
        if (! $row) {
            return [];
        }

        $out = [];
        foreach (self::DISEASES as $column => $label) {
            if (! empty($row->{$column})) {
                $out[] = ['name' => __($label), 'medicine' => $row->{$column . '_medicine'} ?? null];
            }
        }

        return $out;
    }
}
