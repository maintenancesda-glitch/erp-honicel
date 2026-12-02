<?php

namespace App\Services;

use App\Models\Quotation;
use App\Models\QuotationItem;

class QuotationService
{
    public function __construct(
        private HoneycombCalculatorService $calculator,
        private ProductionCostService $costService,
    ) {
    }

    /**
     * Hitung ulang seluruh item secara server-side (otoritatif) lalu total dokumen.
     */
    public function recalculate(Quotation $quotation): Quotation
    {
        $quotation->loadMissing('items.corePaper', 'items.topPaper', 'items.bottomPaper', 'items.glue');

        $subtotal = 0.0;

        foreach ($quotation->items as $item) {
            /** @var QuotationItem $item */
            $spec = ProductionCostService::specFromQuotationItem($item);
            $calc = $this->calculator->calculate($spec);

            $cost = $this->costService->calculate($calc, [
                'margin_percentage' => (float) $item->margin_percentage,
                'core_paper_price' => (float) ($item->corePaper?->avg_price ?: 7750),
                'liner_paper_price' => (float) ($item->topPaper?->avg_price ?: 8500),
                'glue_price' => (float) ($item->glue?->avg_price ?: 20000),
            ]);

            $itemSubtotal = round($cost['selling_price_per_unit'] * (float) $item->quantity, 2);

            $item->update([
                'est_core_weight_kg' => $calc['core_paper_net_kg'],
                'est_skin_weight_kg' => $calc['skin_paper_net_kg'],
                'est_glue_weight_kg' => $calc['glue_net_kg'],
                'est_total_weight_kg' => $calc['total_net_fg_kg'],
                'est_man_hours' => $calc['total_man_hours'],
                'est_lead_time_hours' => $calc['total_lead_hours'],
                'est_hpp_per_pcs' => $cost['hpp_per_unit'],
                'selling_price_per_pcs' => $cost['selling_price_per_unit'],
                'subtotal' => $itemSubtotal,
                'calc_snapshot' => $calc + ['cost' => $cost],
            ]);

            $subtotal += $itemSubtotal;
        }

        $discount = (float) $quotation->discount_percentage;
        $tax = (float) $quotation->tax_percentage;

        $quotation->update([
            'subtotal' => round($subtotal, 2),
            'total' => round($subtotal * (1 - $discount / 100) * (1 + $tax / 100), 2),
        ]);

        return $quotation->refresh();
    }
}
