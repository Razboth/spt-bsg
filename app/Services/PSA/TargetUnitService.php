<?php

namespace App\Services\PSA;

use App\Http\Controllers\Controller;
use App\Http\Requests\PSA\TargetAgentRequest;
use App\Http\Requests\PSA\TargetPeriodRequest;
use App\Http\Requests\PSA\TargetUnitRequest;
use App\Models\PSA\TargetAgent;
use App\Models\PSA\TargetAgentDetail;
use App\Models\PSA\TargetPeriod;
use App\Models\Setting\AppMasterData;
use App\Repositories\PSA\TargetUnitRepository;
use App\Models\PSA\TargetUnit;
use App\Services\Setting\AppParameterService;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class TargetUnitService extends Controller
{
    private const ACTIVE_EMPLOYEE_STATUS_CODE = 'PMSP001';
    /** Share of the branch target each manager / assistant manager receives, in percent. */
    public const MANAGER_SHARE_PERCENT = 10;

    /** target_units.type for Target Account (products); 2 is Target Activity. */
    private const TYPE_ACCOUNT = '1';

    private TargetUnitRepository $targetUnitRepository;
    private TargetUnitDetailService $targetUnitDetailService;
    private TargetPeriodService $targetPeriodService;
    private TargetAgentService $targetAgentService;
    private AgentService $agentService;
    private AppParameterService $appParameterService;
    private SettingPositionProductService $settingPositionProductService;

    public function __construct()
    {
        $this->targetUnitRepository = new TargetUnitRepository(
            new TargetUnit()
        );
        $this->targetUnitDetailService = new TargetUnitDetailService();
        $this->targetPeriodService = new TargetPeriodService();
        $this->targetAgentService = new TargetAgentService();
        $this->agentService = new AgentService();
        $this->appParameterService = new AppParameterService();
        $this->settingPositionProductService = new SettingPositionProductService();
    }

    public function getTargetUnits($columns = []): Builder
    {
        $query = $this->targetUnitRepository->query();

        if (count($columns) > 0) {
            $query->select($columns);
        }

        return $query;
    }

    public function getTargetUnitById(string $id): TargetUnit
    {
        return $this->targetUnitRepository->getById($id);
    }

    public function getTargetUnitForArray(): array
    {
        return $this->getTargetUnits(['id', 'name'])->pluck('name', 'id')->toArray();
    }

    public function save(TargetUnitRequest $request): void
    {
        $target = $this->targetUnitRepository->updateOrCreate([
            'total' => resetCurrency($request->total),
        ], [
            'period_id' => $request->period_id,
            'unit_id' => $request->unit_id,
            'product_id' => $request->product_id,
            'type' => $request->type,
        ]);

        $period = $this->targetPeriodService->getTargetPeriodById($request->period_id);
        $year = substr($period->start_date, 0, 4);

        foreach ($request->get('amount') as $key => $value) {
            $this->targetUnitDetailService->save([
                'target_unit_id' => $target->id,
                'month' => $key,
                'year' => $year,
                'amount' => resetCurrency($value)
            ]);
        }

        $this->cascadeToAgents($request, $year);
    }

    /**
     * Active sales in a branch: rank Sales (parameter PS), status Aktif, leave date not yet passed.
     * With a product (Target Account), only those whose position has it in Setting Produk Jabatan.
     */
    public function getEligibleSales(string $unitId, ?string $productId = null, ?string $type = null): Collection
    {
        $sales = $this->activeAgentsInUnit($unitId, $this->appParameterService->getParameterByCode('PS')->value);

        return $this->filterByPositionProduct($sales, $productId, $type);
    }

    /**
     * Active managers and assistant managers in a branch (rank Manager), filtered like getEligibleSales.
     */
    public function getEligibleManagers(string $unitId, ?string $productId = null, ?string $type = null): Collection
    {
        $managerRankId = $this->agentService->getManagerRankId();
        $managers = $managerRankId ? $this->activeAgentsInUnit($unitId, $managerRankId) : collect();

        return $this->filterByPositionProduct($managers, $productId, $type);
    }

    /**
     * Keep agents whose position lists the product as a product or booster in Setting Produk Jabatan.
     * Only Target Account (type 1) is about products; Target Activity is left as is.
     */
    private function filterByPositionProduct(Collection $agents, ?string $productId, ?string $type): Collection
    {
        if (empty($productId) || $type != self::TYPE_ACCOUNT) {
            return $agents;
        }

        $productsByPosition = [];

        return $agents->filter(function ($agent) use ($productId, &$productsByPosition) {
            $positionId = $agent->position_id;
            if (!array_key_exists($positionId, $productsByPosition)) {
                $productsByPosition[$positionId] = collect($this->settingPositionProductService->getProductsByPosition($positionId))
                    ->merge($this->settingPositionProductService->getBoostersByPosition($positionId) ?? []);
            }

            return $productsByPosition[$positionId]->contains($productId);
        })->values();
    }

    private function activeAgentsInUnit(string $unitId, string $rankId): Collection
    {
        $activeStatusId = AppMasterData::where('app_master_category_code', 'PMSP')
            ->where('code', self::ACTIVE_EMPLOYEE_STATUS_CODE)
            ->value('id');

        return $this->agentService->getAgent()
            ->where('unit_id', $unitId)
            ->where('rank_id', $rankId)
            ->where('status_id', $activeStatusId)
            ->where(function (Builder $query) {
                $query->whereNull('leave_date')
                    ->orWhere('leave_date', '>', now()->toDateString());
            })
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }

    /**
     * Cascade the branch target to its people, overwriting their targets:
     * each manager / assistant manager gets 10% of the branch target, and the rest
     * is split evenly across the sales. Targets of people in this branch who are
     * no longer eligible are removed.
     */
    private function cascadeToAgents(TargetUnitRequest $request, string $year): void
    {
        $managers = $this->getEligibleManagers($request->unit_id, $request->product_id, $request->type)->values();
        $sales = $this->getEligibleSales($request->unit_id, $request->product_id, $request->type)->values();
        $agentIds = $managers->pluck('id')->merge($sales->pluck('id'));

        $staleTargetIds = TargetAgent::query()
            ->where('target_period_id', $request->period_id)
            ->where('product_id', $request->product_id)
            ->where('type', $request->type)
            ->whereNotIn('agent_id', $agentIds)
            ->whereHas('agent', fn (Builder $query) => $query->where('unit_id', $request->unit_id))
            ->pluck('id');

        if ($staleTargetIds->isNotEmpty()) {
            TargetAgentDetail::whereIn('target_agent_id', $staleTargetIds)->delete();
            TargetAgent::whereIn('id', $staleTargetIds)->delete();
        }

        if ($sales->isEmpty()) {
            return;
        }

        $totalShares = $this->splitBranchTarget(resetCurrency($request->total), $managers->count(), $sales->count());
        $monthShares = collect($request->get('amount'))
            ->map(fn ($value) => $this->splitBranchTarget(resetCurrency($value), $managers->count(), $sales->count()));

        foreach ($managers->concat($sales)->values() as $index => $agent) {
            $target = TargetAgent::updateOrCreate([
                'target_period_id' => $request->period_id,
                'product_id' => $request->product_id,
                'type' => $request->type,
                'agent_id' => $agent->id,
            ], [
                'total' => $totalShares[$index],
            ]);

            foreach ($monthShares as $month => $shares) {
                TargetAgentDetail::updateOrCreate([
                    'target_agent_id' => $target->id,
                    'month' => $month,
                    'year' => $year,
                ], [
                    'amount' => $shares[$index],
                ]);
            }
        }
    }

    /**
     * Shares of a branch amount, managers first then sales, adding up exactly to the amount:
     * each manager gets MANAGER_SHARE_PERCENT of it, the sales split what is left evenly.
     *
     * @return int[]
     */
    private function splitBranchTarget(float|int|string $amount, int $managerCount, int $salesCount): array
    {
        $amount = (int) round((float) $amount);
        $managerShare = (int) round($amount * self::MANAGER_SHARE_PERCENT / 100);
        $salesAmount = max(0, $amount - ($managerShare * $managerCount));

        return array_merge(
            array_fill(0, $managerCount, $managerShare),
            $this->splitEvenly($salesAmount, $salesCount),
        );
    }

    /**
     * Split a whole number into $parts integers that add up exactly to it;
     * the remainder goes one by one to the first parts.
     *
     * @return int[]
     */
    private function splitEvenly(int $amount, int $parts): array
    {
        $base = intdiv($amount, $parts);
        $remainder = $amount - ($base * $parts);

        $shares = [];
        for ($i = 0; $i < $parts; $i++) {
            $shares[] = $base + ($i < $remainder ? 1 : 0);
        }

        return $shares;
    }

    public function delete(string $id): void
    {
        $this->targetUnitRepository->destroy($id);
    }
}
