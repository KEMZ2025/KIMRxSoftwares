<?php

namespace App\Support\Intelligence;

use DateTimeImmutable;

final class ExpiryIntelligence
{
    public function summarize(PilotScope $scope): array
    {
        $inventory = new InventoryIntelligence();
        $stock = $inventory->stock($scope, details: true);
        $today = $scope->through;
        $groups = array_fill_keys(['expired', '0-30', '31-60', '61-90', '91-180', 'later', 'undated'], [
            'batches' => 0, 'known' => 0, 'unknown' => 0, 'at_risk' => 0, 'risk' => 0, 'unknown_risk' => 0, 'top' => [],
        ]);
        $review = $holds = $long = [];
        $risk = $unknown = $affected = $knownFree = $unknownFree = 0;

        foreach ($inventory->products($scope) as $p) {
            $item = $stock[$p->id] ?? [];
            $sales = [
                IntelligenceEngine::minorUnits($p->q30 ?? 0),
                IntelligenceEngine::minorUnits($p->q60 ?? 0),
                IntelligenceEngine::minorUnits($p->q90 ?? 0),
            ];
            $product = ['id' => $p->id, 'name' => $p->name];
            if (!empty($item['review']) || $sales[0] < 0 || $sales[1] < $sales[0] || $sales[2] < $sales[1]) {
                $review[] = $product;
                continue;
            }
            if (empty($item['lots'])) {
                continue;
            }

            $knownFree += $item['value'];
            $unknownFree += $item['unknown'];
            $weighted = array_sum($sales);
            $cover = $weighted ? $item['free'] * 180 / $weighted : null;
            $product += ['cover' => $cover, 'free' => $item['free'], 'days_sold' => (int) $p->selling_days];
            if ($cover !== null && $cover > 365) {
                $long[] = $product;
            }
            $allocated = $productRisk = $productValue = 0;
            foreach ($item['lots'] as $lot) {
                $days = $lot['expiry'] === null ? null : (int) $today->diff(
                    new DateTimeImmutable($lot['expiry'], $today->getTimezone())
                )->format('%r%a');
                $key = match (true) {
                    $days === null => 'undated',
                    $days < 0 => 'expired',
                    $days <= 30 => '0-30',
                    $days <= 60 => '31-60',
                    $days <= 90 => '61-90',
                    $days <= 180 => '91-180',
                    default => 'later',
                };
                $group = &$groups[$key];
                $group['batches']++;
                if ($lot['cost'] === null) {
                    $group['unknown']++;
                } else {
                    $group['known'] += (int) round($lot['free'] * $lot['cost'] / 100);
                }
                $left = $value = null;
                if ($days !== null && $days >= 0 && $days <= 180) {
                    // Earliest expiry first. Count only complete days after today through expiry.
                    // Carry forward projected sales, not discarded units or rounded daily rates.
                    $capacity = (int) floor($weighted * $days / 180);
                    $sold = min($lot['free'], max(0, $capacity - $allocated));
                    $allocated += $sold;
                    $left = $lot['free'] - $sold;
                    $value = $lot['cost'] === null ? null : (int) round($left * $lot['cost'] / 100);
                    if ($left > 0) {
                        $group['at_risk']++;
                        $affected++;
                        $productRisk += $left;
                        if ($value === null) {
                            $group['unknown_risk']++;
                            $unknown++;
                        } else {
                            $group['risk'] += $value;
                            $risk += $value;
                            $productValue += $value;
                        }
                    }
                }
                if ($left > 0 || $key === 'expired') {
                    $group['top'][] = $product + ['lot' => $lot, 'left' => $left, 'value' => $value,
                        'rank' => (int) round(($left ?? $lot['free']) * ($lot['cost'] ?? 0) / 100)];
                }
                unset($group);
            }
            if ($productRisk && ($cover === null || $cover > 90)) {
                $holds[] = $product + ['exposed' => $productRisk, 'known_risk' => $productValue];
            }
        }
        foreach ($groups as &$group) {
            $group['top'] = collect($group['top'])->sortByDesc('rank')->take(5)->values()->all();
        }
        unset($group);

        return [
            'today' => $today->toDateString(), 'start' => $today->subDays(90)->toDateString(),
            'end' => $today->subDay()->toDateString(), 'groups' => $groups,
            'risk' => $risk, 'unknown_risk' => $unknown, 'at_risk' => $affected,
            'known_free' => $knownFree, 'unknown_free' => $unknownFree, 'review' => $review,
            'holds' => collect($holds)->sortByDesc('known_risk')->values()->all(),
            'long' => collect($long)->sortByDesc('cover')->values()->all(),
        ];
    }
}
