<?php

namespace App\Http\Controllers\Admin;

use App\Exports\AgentAccountExport;
use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\AgentExpense;
use App\Models\MoneyTransfer;
use App\Services\AgentCustodyStatementService;
use App\Services\AgentVaultReturnService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ExpenseController extends Controller
{
    public function agent_expenses(Request $request, Agent $agent)
    {
        [$from, $to, $day] = $this->statementPeriod($request);

        $statementService = app(AgentCustodyStatementService::class);
        $statement = $statementService->build($agent, $from, $to);
        $statementRows = $statement['rows']->map(fn (array $row) => $row['model'])->values();
        $balancesByKey = $statement['balances_by_key'];
        $openingBalance = $statement['opening_balance'];
        $closingBalance = $statement['closing_balance'];
        $effectiveByKey = [];
        foreach ($statement['rows'] as $row) {
            $effectiveByKey[$row['key']] = $row['effective_at'];
        }

        $walletBalance = round((float) $agent->wallet, 2);
        $statementBalance = ($from || $to)
            ? $statementService->build($agent)['closing_balance']
            : $closingBalance;
        $walletGap = round($walletBalance - $statementBalance, 2);

        $this->loadStatementRelations($statementRows);

        $periodExpenseIds = $statementRows
            ->filter(fn ($item) => $item instanceof AgentExpense)
            ->pluck('id');
        $awaitingReviewIds = $periodExpenseIds->isEmpty()
            ? collect()
            : $agent->expenses()
                ->awaitingDashboardReview()
                ->whereIn('id', $periodExpenseIds)
                ->pluck('id')
                ->flip();

        $pendingVaultReturnIds = $statementRows
            ->filter(fn ($item) => $item instanceof MoneyTransfer
                && (int) $item->type === MoneyTransfer::vaultReturnPending)
            ->pluck('id')
            ->flip();

        $search = trim((string) $request->input('q', ''));
        $sort = (string) $request->input('sort', 'review');
        $dir = strtolower((string) $request->input('dir', 'asc')) === 'desc' ? 'desc' : 'asc';
        $filteredRows = $this->filterStatementRows($statementRows, $search);
        $filteredRows = $this->sortStatementRows($filteredRows, $sort, $dir, $balancesByKey, $effectiveByKey);
        if (! in_array($sort, ['id', 'title', 'value', 'balance_before', 'balance_after', 'date'], true)) {
            $sort = 'review';
            [$pendingRows, $otherRows] = $filteredRows->partition(fn ($item) => $item instanceof AgentExpense
                ? $awaitingReviewIds->has($item->id)
                : $pendingVaultReturnIds->has($item->id));
            $filteredRows = $pendingRows->concat($otherRows)->values();
        }

        $perPage = (int) $request->input('per_page', 25);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 25;
        }
        $page = max(1, (int) $request->input('page', 1));
        $allExpenses = new LengthAwarePaginator(
            $filteredRows->forPage($page, $perPage)->values(),
            $filteredRows->count(),
            $perPage,
            $page,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        $statementCount = $statementRows->count();

        return view('admin.agents.expenses.index', compact(
            'allExpenses',
            'statementRows',
            'statementCount',
            'agent',
            'awaitingReviewIds',
            'pendingVaultReturnIds',
            'balancesByKey',
            'openingBalance',
            'closingBalance',
            'effectiveByKey',
            'walletBalance',
            'statementBalance',
            'walletGap',
            'from',
            'to',
            'day',
            'search',
            'sort',
            'dir',
            'perPage'
        ));
    }

    private function loadStatementRelations(Collection $rows): void
    {
        $expenseModels = new EloquentCollection(
            $rows->filter(fn ($item) => $item instanceof AgentExpense)->all()
        );
        if ($expenseModels->isNotEmpty()) {
            $expenseModels->loadMissing(['bookingService.agent', 'bookingService.creator', 'booking', 'images', 'service', 'agent']);
        }

        $transferModels = new EloquentCollection(
            $rows->filter(fn ($item) => $item instanceof MoneyTransfer)->all()
        );
        if ($transferModels->isNotEmpty()) {
            $transferModels->loadMissing(['transferer', 'transfered']);
        }
    }

    private function filterStatementRows(Collection $rows, string $search): Collection
    {
        if ($search === '') {
            return $rows->values();
        }

        $needle = mb_strtolower($search);

        return $rows->filter(function ($item) use ($needle) {
            $haystack = mb_strtolower(trim(implode(' ', [
                (string) $item->id,
                (string) ($item->title ?? ''),
                (string) ($item->value ?? ''),
                (string) ($item->responsible_name ?? ''),
                (string) ($item->transferer?->name ?? ''),
                (string) ($item->transfered?->name ?? ''),
                (string) ($item->booking?->booking_number ?? ''),
            ])));

            return str_contains($haystack, $needle);
        })->values();
    }

    private function sortStatementRows(Collection $rows, string $sort, string $dir, array $balancesByKey, array $effectiveByKey): Collection
    {
        $allowed = ['id', 'title', 'value', 'balance_before', 'balance_after', 'date'];
        if (! in_array($sort, $allowed, true)) {
            $sort = 'date';
        }

        $sorted = $rows->sort(function ($left, $right) use ($sort, $balancesByKey, $effectiveByKey) {
            $leftKey = $this->statementRowKey($left);
            $rightKey = $this->statementRowKey($right);
            $leftValue = $this->statementSortValue($left, $leftKey, $sort, $balancesByKey, $effectiveByKey);
            $rightValue = $this->statementSortValue($right, $rightKey, $sort, $balancesByKey, $effectiveByKey);

            if ($leftValue == $rightValue) {
                return strcmp($leftKey, $rightKey);
            }

            return $leftValue <=> $rightValue;
        })->values();

        return $dir === 'desc' ? $sorted->reverse()->values() : $sorted;
    }

    private function statementRowKey($item): string
    {
        return $item instanceof AgentExpense ? 'expense:' . $item->id : 'transfer:' . $item->id;
    }

    private function statementSortValue($item, string $key, string $sort, array $balancesByKey, array $effectiveByKey)
    {
        return match ($sort) {
            'id' => (int) $item->id,
            'title' => mb_strtolower((string) ($item->title ?? '')),
            'value' => (float) ($item->value ?? 0),
            'balance_before' => (float) ($balancesByKey[$key]['balance_before'] ?? 0),
            'balance_after' => (float) ($balancesByKey[$key]['balance_after'] ?? 0),
            default => optional($effectiveByKey[$key] ?? null)->timestamp ?? 0,
        };
    }

    public function export_agent_expenses(Request $request, Agent $agent)
    {
        [$from, $to] = $this->statementPeriod($request);
        $filename = 'agent-account-' . $agent->id . '-' . now()->format('Y-m-d') . '.xlsx';

        return Excel::download(
            new AgentAccountExport($agent, $from, $to),
            $filename
        );
    }

    /**
     * @return array{0: ?string, 1: ?string, 2: ?string}
     */
    private function statementPeriod(Request $request): array
    {
        $day = $request->input('day');
        if (is_string($day) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
            return [$day, $day, $day];
        }

        return [$request->input('from'), $request->input('to'), null];
    }

    public function review_agent_expenses(Agent $agent, Request $request)
    {
        $ids = $request->input('ids');
        if (is_string($ids)) {
            $ids = array_filter(array_map('intval', explode(',', $ids)));
        } elseif (is_array($ids)) {
            $ids = array_values(array_filter(array_map('intval', $ids)));
        } else {
            $ids = null; // مراجعة الكل
        }

        if ($ids !== null && $ids === []) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'اختر إيصالاً واحداً على الأقل'], 422);
            }

            return back()->with('error', 'اختر إيصالاً واحداً على الأقل');
        }

        try {
            $count = app(\App\Services\StageExpenseService::class)->markReviewed(
                $agent->id,
                $ids,
                auth()->id()
            );
            $message = $count
                ? "تمت مراجعة {$count} إيصال وخصم العهدة"
                : 'لا توجد إيصالات بانتظار المراجعة';

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $message,
                    'count' => $count,
                    'ids' => $ids ?? [],
                ], 200);
            }

            return back()->with('success', $message);
        } catch (\Exception $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500);
            }

            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * موافقة على إيصال واحد من صفحة مصروفات المندوب.
     */
    public function approve($id)
    {
        try {
            $expense = AgentExpense::findOrFail($id);
            $count = app(\App\Services\StageExpenseService::class)->markReviewed(
                (int) $expense->agent_id,
                [$expense->id],
                auth()->id()
            );

            if (request()->ajax() || request()->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $count ? 'تمت الموافقة على الإيصال' : 'الإيصال غير بانتظار المراجعة',
                ], 200);
            }

            return back()->with('success', $count ? 'تمت الموافقة على الإيصال' : 'الإيصال غير بانتظار المراجعة');
        } catch (\Exception $Exception) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            if (request()->ajax() || request()->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $Exception->getMessage(),
                ], $Exception instanceof HttpExceptionInterface
                    ? $Exception->getStatusCode()
                    : 500);
            }

            return back()->with('error', $Exception->getMessage());
        }
    }

    public function approve_vault_return($id)
    {
        try {
            app(AgentVaultReturnService::class)->approve((int) $id);

            if (request()->ajax() || request()->wantsJson()) {
                return response()->json(['success' => true, 'message' => 'تمت الموافقة على التحويل للخزنة'], 200);
            }

            return back()->with('success', 'تمت الموافقة على التحويل للخزنة');
        } catch (\Exception $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            if (request()->ajax() || request()->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500);
            }

            return back()->with('error', $e->getMessage());
        }
    }

    public function reject_vault_return($id)
    {
        try {
            app(AgentVaultReturnService::class)->reject((int) $id);

            if (request()->ajax() || request()->wantsJson()) {
                return response()->json(['success' => true, 'message' => 'تم رفض التحويل وإعادة المبلغ للمندوب'], 200);
            }

            return back()->with('success', 'تم رفض التحويل وإعادة المبلغ للمندوب');
        } catch (\Exception $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            if (request()->ajax() || request()->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500);
            }

            return back()->with('error', $e->getMessage());
        }
    }

    public function booking_container_expenses($id)
    {
        $allExpenses = AgentExpense::with(['agent', 'bookingService.agent', 'bookingService.creator', 'images'])
            ->where('booking_container_id', $id)->get();

        return view('admin.bookings.booking-containers.expenses', compact('allExpenses'));
    }

    /**
     * إرجاع إيصال معتمد إلى بانتظار المراجعة دون حذفه.
     */
    public function unreview($id)
    {
        try {
            request()->validate(['version' => 'required|integer|min:1']);
            $expense = AgentExpense::findOrFail($id);
            app(\App\Services\StageExpenseService::class)->unreview(
                (int) $expense->agent_id,
                $expense->id,
                (int) request('version')
            );

            if (request()->ajax() || request()->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'تم إرجاع الإيصال إلى بانتظار المراجعة',
                ], 200);
            }

            return back()->with('success', 'تم إرجاع الإيصال إلى بانتظار المراجعة');
        } catch (\Exception $Exception) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            if (request()->ajax() || request()->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $Exception->getMessage(),
                ], $Exception instanceof HttpExceptionInterface
                    ? $Exception->getStatusCode()
                    : 500);
            }

            return back()->with('error', $Exception->getMessage());
        }
    }

    public function destroy($id)
    {
        try {
            request()->validate(['version' => 'required|integer|min:1']);
            $expense = AgentExpense::findOrFail($id);
            app(\App\Services\StageExpenseService::class)->change((int) $expense->agent_id, $expense->id, (int) request('version'), null, null, true);

            if (request()->ajax() || request()->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => __('alerts.deleted_successfully'),
                ], 200);
            }

            return back()->with('success', __('alerts.deleted_successfully'));
        } catch (\Exception $Exception) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            if (request()->ajax() || request()->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $Exception->getMessage(),
                ], 500);
            }

            return back()->with('error', $Exception->getMessage());
        }
    }
}
