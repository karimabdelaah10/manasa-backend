<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\Accounts\AddAdjustment;
use App\Actions\Accounts\PayoutSettlement;
use App\Actions\Accounts\SettleTeacherAccount;
use App\Enums\LedgerState;
use App\Http\Controllers\Controller;
use App\Models\Halaqa;
use App\Models\TeacherSettlement;
use App\Models\User;
use App\Support\TeacherAccount;
use App\Support\Visibility;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * «حسابات المعلمين»: each teacher's current account, settlements (اعتماد), payouts (صرف) and adjustments (تسوية).
 * Teachers come from Visibility::teachers: the super admin sees all, an admin only the teachers assigned to him (others are a 404).
 */
class TeacherAccountController extends Controller
{
    public const FILTERS = ['all' => 'الكل', 'balance' => 'عنده رصيد', 'due' => 'عنده مستحق'];

    public function index(Request $request): View
    {
        Gate::authorize('viewTeachers', User::class);
        $filter = array_key_exists($request->query('status'), self::FILTERS) ? $request->query('status') : 'all';
        $q = trim((string) $request->query('q'));

        $current = DB::table('teacher_ledger')->whereColumn('teacher_ledger.teacher_id', 'users.id')->where('state', LedgerState::Current->value);
        $unpaid = DB::table('teacher_settlements')->whereColumn('teacher_settlements.teacher_id', 'users.id')->whereNull('paid_at');

        $teachers = Visibility::teachers($request->user())
            ->with('country')
            ->addSelect(['users.*'])
            ->selectSub((clone $current)->selectRaw('coalesce(sum(amount), 0)'), 'current_balance')
            ->selectSub((clone $current)->selectRaw('coalesce(sum(minutes), 0)'), 'current_minutes')
            ->selectSub((clone $current)->selectRaw('count(distinct currency)'), 'current_currencies')
            ->selectSub((clone $current)->selectRaw('min(currency)'), 'current_currency')
            ->selectSub(DB::table('teacher_settlements')->whereColumn('teacher_settlements.teacher_id', 'users.id')->selectRaw('max(settled_at)'), 'last_settled_at')
            ->selectSub((clone $unpaid)->selectRaw('coalesce(sum(amount), 0)'), 'due_amount')
            ->selectSub((clone $unpaid)->selectRaw('min(currency)'), 'due_currency')
            ->when($filter === 'balance', fn ($w) => $w->whereExists((clone $current)->selectRaw('1')))
            ->when($filter === 'due', fn ($w) => $w->whereExists((clone $unpaid)->selectRaw('1')))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('users.name', 'like', "%$q%")->orWhere('users.phone', 'like', "%$q%")))
            ->orderBy('users.name')
            ->paginate(15)
            ->withQueryString();

        return view('dashboard.teacher-accounts.index', ['teachers' => $teachers, 'filter' => $filter, 'filters' => self::FILTERS, 'q' => $q, 'viewer' => $request->user()]);
    }

    public function show(Request $request, User $teacher): View
    {
        Gate::authorize('viewTeachers', User::class);
        $teacher->load('country');
        $summary = TeacherAccount::summary($teacher);

        $entries = TeacherAccount::current($teacher)->with('halaqa.council', 'creator')->orderBy('id')->paginate(30, ['*'], 'entries')->withQueryString();

        return view('dashboard.teacher-accounts.show', [
            'teacher' => $teacher,
            'viewer' => $request->user(),
            'summary' => $summary,
            'currency' => TeacherAccount::currency($teacher, $summary),
            'mixed' => count($summary['currencies']) > 1,
            'entries' => $entries,
            'settlements' => TeacherSettlement::with('settler', 'payer')->where('teacher_id', $teacher->id)->orderByDesc('id')->limit(50)->get(),
            'halaqas' => Halaqa::whereHas('council', fn ($c) => $c->where('teacher_id', $teacher->id))->where('locked', true)->orderByDesc('scheduled_at')->limit(100)->get(),
        ]);
    }

    public function settle(Request $request, User $teacher, SettleTeacherAccount $settle): RedirectResponse
    {
        Gate::authorize('viewTeachers', User::class);
        $data = $request->validate(['notes' => ['nullable', 'string', 'max:1000']], [], ['notes' => 'ملاحظات']);

        $settlement = $settle($teacher, $request->user(), $data['notes'] ?? null);

        return redirect()->route('dashboard.teacher-accounts.show', $teacher)
            ->with('status', 'اتعتمد الحساب الجاري: '.TeacherAccount::money($settlement->amount, $settlement->currency).' مستحقين للصرف.');
    }

    public function adjust(Request $request, User $teacher, AddAdjustment $adjust): RedirectResponse
    {
        Gate::authorize('viewTeachers', User::class);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'between:-99999999.99,99999999.99'],
            'reason' => ['required', 'string', 'max:1000'],
            'halaqa_id' => ['nullable', 'integer'],
        ], [], ['amount' => 'المبلغ', 'reason' => 'السبب', 'halaqa_id' => 'الحلقة']);

        $halaqa = ! empty($data['halaqa_id'])
            ? Halaqa::whereIn('council_id', Visibility::councils($request->user())->select('councils.id'))->findOrFail($data['halaqa_id'])
            : null;

        $adjust($teacher, $request->user(), $data['amount'], $data['reason'], $halaqa);

        return redirect()->route('dashboard.teacher-accounts.show', $teacher)->with('status', 'اتضافت التسوية للحساب الجاري.');
    }

    public function payout(Request $request, TeacherSettlement $settlement, PayoutSettlement $payout): RedirectResponse
    {
        Gate::authorize('viewTeachers', User::class);
        $data = $request->validate([
            'payment_method' => ['required', 'string', 'max:100'],
            'payment_reference' => ['nullable', 'string', 'max:190'],
        ], [], ['payment_method' => 'طريقة الصرف', 'payment_reference' => 'المرجع']);

        $payout($settlement, $request->user(), $data['payment_method'], $data['payment_reference'] ?? null);

        return redirect()->route('dashboard.teacher-accounts.show', $settlement->teacher_id)->with('status', 'اتسجل الصرف.');
    }
}
