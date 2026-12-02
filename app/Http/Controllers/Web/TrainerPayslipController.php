<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Payslip;
use App\Services\PayrollService;
use App\Services\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TrainerPayslipController extends Controller
{
    private function ownPaidPayslips(Request $request): Builder
    {
        $user = $request->user();
        $tenant = TenantContext::getTenant();
        abort_unless($user && $user->role === 'trainer' && $tenant && (int) $user->tenant_id === (int) $tenant->id && strtoupper((string) $user->status) === 'ACTIVE', 403);

        return Payslip::query()
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $user->id)
            ->where('status', Payslip::STATUS_PAID);
    }

    public function index(Request $request): Response
    {
        $query = $this->ownPaidPayslips($request);
        $years = (clone $query)->select('year')->distinct()->orderByDesc('year')->pluck('year');
        $validated = $request->validate(['year' => 'nullable|integer|between:2020,2035']);
        $year = (int) ($validated['year'] ?? $years->first() ?? now()->year);
        $latest = (clone $query)->orderByDesc('year')->orderByDesc('month')->orderByDesc('id')->first();
        $payslips = (clone $query)->where('year', $year)->orderByDesc('month')->orderByDesc('id')->paginate(12)->withQueryString();
        $tenant = TenantContext::getTenant();

        return response()->view('trainer.payslips', compact('tenant', 'years', 'year', 'latest', 'payslips'))
            ->header('Cache-Control', 'private, no-store, max-age=0');
    }

    public function document(Request $request, int $id, PayrollService $payrollService): Response
    {
        $payslip = $this->ownPaidPayslips($request)->with(['user.trainerProfile', 'branch'])->findOrFail($id);
        $tenant = TenantContext::getTenant();
        $staffConfig = $payrollService->getStaffSalaryConfig($payslip->user);

        return response()->view('app.payroll.payslip-document', [
            'payslip' => $payslip,
            'tenant' => $tenant,
            'staffConfig' => $staffConfig,
            'trainerDocument' => true,
        ])->header('Cache-Control', 'private, no-store, max-age=0');
    }
}
