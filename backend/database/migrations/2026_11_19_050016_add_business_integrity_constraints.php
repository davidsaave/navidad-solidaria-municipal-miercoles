<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const CHECKS = [
        'campaigns_year_check' => 'ALTER TABLE campaigns ADD CONSTRAINT campaigns_year_check CHECK (year BETWEEN 2000 AND 9999)',
        'campaigns_dates_check' => 'ALTER TABLE campaigns ADD CONSTRAINT campaigns_dates_check CHECK (starts_on IS NULL OR ends_on IS NULL OR ends_on >= starts_on)',
        'children_rut_hmac_check' => "ALTER TABLE children ADD CONSTRAINT children_rut_hmac_check CHECK (rut_hmac IS NULL OR rut_hmac ~ '^[0-9a-f]{64}$')",
        'children_rut_pair_check' => 'ALTER TABLE children ADD CONSTRAINT children_rut_pair_check CHECK ((rut_ciphertext IS NULL) = (rut_hmac IS NULL))',
        'guardians_rut_hmac_check' => "ALTER TABLE guardians ADD CONSTRAINT guardians_rut_hmac_check CHECK (rut_hmac ~ '^[0-9a-f]{64}$')",
        'suppliers_rut_pair_check' => 'ALTER TABLE suppliers ADD CONSTRAINT suppliers_rut_pair_check CHECK ((rut_ciphertext IS NULL) = (rut_hmac IS NULL))',
        'suppliers_rut_hmac_check' => "ALTER TABLE suppliers ADD CONSTRAINT suppliers_rut_hmac_check CHECK (rut_hmac IS NULL OR rut_hmac ~ '^[0-9a-f]{64}$')",
        'campaign_code_counter_number_check' => 'ALTER TABLE campaign_code_counters ADD CONSTRAINT campaign_code_counter_number_check CHECK (last_number >= 0)',
        'campaign_registration_sequence_check' => 'ALTER TABLE campaign_registrations ADD CONSTRAINT campaign_registration_sequence_check CHECK (sequence_number > 0)',
        'campaign_registration_cancel_check' => "ALTER TABLE campaign_registrations ADD CONSTRAINT campaign_registration_cancel_check CHECK ((status = 'anulado' AND cancelled_at IS NOT NULL AND cancellation_reason IS NOT NULL AND length(btrim(cancellation_reason)) > 0) OR (status <> 'anulado' AND cancelled_at IS NULL AND cancellation_reason IS NULL))",
        'toy_age_range_check' => 'ALTER TABLE toys ADD CONSTRAINT toy_age_range_check CHECK ((recommended_age_min IS NULL OR recommended_age_min BETWEEN 1 AND 10) AND (recommended_age_max IS NULL OR recommended_age_max BETWEEN 1 AND 10) AND (recommended_age_min IS NULL OR recommended_age_max IS NULL OR recommended_age_max >= recommended_age_min))',
        'inventory_balance_quantities_check' => 'ALTER TABLE inventory_balances ADD CONSTRAINT inventory_balance_quantities_check CHECK (on_hand_quantity >= 0 AND reserved_quantity >= 0 AND reserved_quantity <= on_hand_quantity)',
        'purchase_item_quantities_check' => 'ALTER TABLE purchase_items ADD CONSTRAINT purchase_item_quantities_check CHECK (ordered_quantity > 0 AND received_quantity BETWEEN 0 AND ordered_quantity)',
        'purchase_item_money_check' => 'ALTER TABLE purchase_items ADD CONSTRAINT purchase_item_money_check CHECK (unit_net_price_clp BETWEEN 0 AND 900000000000000 AND vat_rate_basis_points = 1900 AND unit_vat_clp BETWEEN 0 AND 171000000000000 AND unit_total_clp BETWEEN 0 AND 1071000000000000 AND unit_total_clp = unit_net_price_clp + unit_vat_clp)',
        'purchase_item_vat_check' => 'ALTER TABLE purchase_items ADD CONSTRAINT purchase_item_vat_check CHECK (unit_vat_clp = round(unit_net_price_clp::numeric * vat_rate_basis_points / 10000))',
        'purchase_receipt_item_quantity_check' => 'ALTER TABLE purchase_receipt_items ADD CONSTRAINT purchase_receipt_item_quantity_check CHECK (quantity > 0)',
        'toy_assignment_quantity_check' => 'ALTER TABLE toy_assignments ADD CONSTRAINT toy_assignment_quantity_check CHECK (quantity > 0)',
        'toy_assignment_cancel_check' => "ALTER TABLE toy_assignments ADD CONSTRAINT toy_assignment_cancel_check CHECK ((status = 'cancelado' AND cancelled_at IS NOT NULL AND cancelled_by IS NOT NULL AND cancellation_reason IS NOT NULL AND length(btrim(cancellation_reason)) > 0) OR (status <> 'cancelado' AND cancelled_at IS NULL AND cancelled_by IS NULL AND cancellation_reason IS NULL))",
        'delivery_authorization_attempts_check' => 'ALTER TABLE delivery_authorizations ADD CONSTRAINT delivery_authorization_attempts_check CHECK (failed_attempts BETWEEN 0 AND 5)',
        'delivery_recipient_snapshot_check' => 'ALTER TABLE deliveries ADD CONSTRAINT delivery_recipient_snapshot_check CHECK (recipient_name_snapshot IS NOT NULL AND length(btrim(recipient_name_snapshot)) > 0)',
        'delivery_item_quantity_check' => 'ALTER TABLE delivery_items ADD CONSTRAINT delivery_item_quantity_check CHECK (quantity > 0)',
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::CHECKS as $statement) {
            DB::statement($statement);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $tables = [
            'campaigns_year_check' => 'campaigns', 'campaigns_dates_check' => 'campaigns',
            'children_rut_hmac_check' => 'children', 'guardians_rut_hmac_check' => 'guardians',
            'suppliers_rut_pair_check' => 'suppliers', 'suppliers_rut_hmac_check' => 'suppliers',
            'children_rut_pair_check' => 'children',
            'campaign_code_counter_number_check' => 'campaign_code_counters',
            'campaign_registration_sequence_check' => 'campaign_registrations',
            'campaign_registration_cancel_check' => 'campaign_registrations',
            'toy_age_range_check' => 'toys', 'inventory_balance_quantities_check' => 'inventory_balances',
            'purchase_item_quantities_check' => 'purchase_items', 'purchase_item_money_check' => 'purchase_items',
            'purchase_item_vat_check' => 'purchase_items',
            'purchase_receipt_item_quantity_check' => 'purchase_receipt_items',
            'toy_assignment_quantity_check' => 'toy_assignments', 'toy_assignment_cancel_check' => 'toy_assignments',
            'delivery_authorization_attempts_check' => 'delivery_authorizations',
            'delivery_recipient_snapshot_check' => 'deliveries', 'delivery_item_quantity_check' => 'delivery_items',
        ];

        foreach ($tables as $constraint => $table) {
            DB::statement(sprintf('ALTER TABLE %s DROP CONSTRAINT %s', $table, $constraint));
        }
    }
};
