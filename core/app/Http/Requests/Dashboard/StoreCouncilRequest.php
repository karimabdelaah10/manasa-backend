<?php

namespace App\Http\Requests\Dashboard;

use App\Enums\UserStatus;
use App\Models\Council;
use App\Models\User;
use App\Support\Slots;
use App\Support\Visibility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreCouncilRequest extends FormRequest
{
    /** the teacher, resolved once in the checks below */
    public ?User $teacher = null;

    /** @var array<int> */
    public array $studentIds = [];

    public function authorize(): bool
    {
        return $this->user()->can('viewAny', Council::class);
    }

    public function rules(): array
    {
        return [
            'teacher_id' => ['required', 'integer'],
            'type' => ['required', Rule::in(['individual', 'group'])],
            'name' => ['nullable', 'string', 'max:120'],
            'starts_at' => ['required', 'date', 'after_or_equal:'.\App\Support\Zone::local(now(), $this->user())->toDateString()],      // "today" is the admin's today
            'student_ids' => ['required', 'array', 'min:1', 'max:50'],
            'student_ids.*' => ['integer', 'distinct'],
        ] + Slots::rules();
    }

    public function attributes(): array
    {
        return ['teacher_id' => 'المعلم', 'type' => 'النوع', 'name' => 'الاسم', 'starts_at' => 'تاريخ البداية',
            'student_ids' => 'الطلاب', 'slots' => 'المواعيد'] + Slots::attributes();
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            $actor = $this->user();

            // only teachers the user can manage (the super admin: any active teacher)
            $this->teacher = Visibility::teachers($actor)->where('users.status', UserStatus::Active->value)->find($this->integer('teacher_id'));
            if (! $this->teacher || ! $actor->can('createFor', [Council::class, $this->teacher])) {
                $v->errors()->add('teacher_id', 'اختار معلم من معلميك.');

                return;
            }

            if (Slots::normalize($this->input('slots')) === null) {
                $v->errors()->add('slots', 'في موعدين في نفس اليوم والساعة.');
            }

            $ids = array_map('intval', $this->input('student_ids'));
            $found = Visibility::students($actor)->where('users.status', UserStatus::Active->value)->whereIn('users.id', $ids)->pluck('users.id')->all();
            if (count($found) !== count($ids)) {
                $v->errors()->add('student_ids', 'في طالب مش متاح ليك أو مش مفعّل.');
            }
            if ($this->input('type') === 'individual' && count($ids) !== 1) {
                $v->errors()->add('student_ids', 'المجلس الفردي فيه طالب واحد بالظبط.');
            }
            $this->studentIds = $ids;
        }];
    }

    public function slots(): array
    {
        return Slots::normalize($this->input('slots'));
    }
}
