<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\DB;

final class PricingController
{
    public function __construct(private array $config) {}

    public function index(): void
    {
        $rules = DB::fetchAll('SELECT r.*, s.name AS supplier_name FROM pricing_rules r LEFT JOIN suppliers s ON s.id = r.supplier_id ORDER BY priority, id');
        $suppliers = DB::fetchAll('SELECT id, name FROM suppliers ORDER BY name');
        echo view('pricing/index', ['app_name' => $this->config['app_name'], 'user' => Auth::user(), 'rules' => $rules, 'suppliers' => $suppliers, 'notice' => flash('notice'), 'error' => flash('error')]);
    }

    public function create(): void
    {
        csrf_check(); Auth::requireAdmin();
        DB::insert('pricing_rules', [
            'name' => trim((string)($_POST['name'] ?? 'Rule')) ?: 'Rule',
            'supplier_id' => (int)($_POST['supplier_id'] ?? 0) ?: null,
            'category_external_id' => trim((string)($_POST['category_external_id'] ?? '')) ?: null,
            'brand' => trim((string)($_POST['brand'] ?? '')) ?: null,
            'markup_percent' => $this->num($_POST['markup_percent'] ?? '0'),
            'min_margin_percent' => trim((string)($_POST['min_margin_percent'] ?? '')) === '' ? null : $this->num($_POST['min_margin_percent']),
            'rounding' => in_array(($_POST['rounding'] ?? 'none'), ['none','integer','ten','hundred','psychological'], true) ? $_POST['rounding'] : 'none',
            'priority' => (int)($_POST['priority'] ?? 100),
            'is_active' => !empty($_POST['is_active']) ? 1 : 0,
        ]);
        \App\AuditLogger::log('pricing_rule_create', 'pricing_rule');
        flash('notice', 'Правило ценообразования сохранено');
        redirect('/pricing');
    }

    public function delete(array $args): void
    {
        csrf_check(); Auth::requireAdmin();
        $id = (int)$args['id'];
        DB::q('DELETE FROM pricing_rules WHERE id = :i', ['i' => $id]);
        \App\AuditLogger::log('pricing_rule_delete', 'pricing_rule', $id);
        flash('notice', 'Правило удалено');
        redirect('/pricing');
    }

    private function num($v): float
    {
        $s = str_replace(',', '.', trim((string)$v));
        return is_numeric($s) ? (float)$s : 0.0;
    }
}
