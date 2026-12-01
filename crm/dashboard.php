<?php
$page_title = 'Dashboard';
$active_nav = 'dashboard';
require_once __DIR__ . '/partials/header.php';

// ── KPI queries ──────────────────────────────────────────────
$stats = [
    'clients'       => 0,
    'new_leads'     => 0,
    'active_orders' => 0,
    'revenue_mtd'   => 0,
    'outstanding'   => 0,
    'quotes_month'  => 0,
    'quotes_sent_m' => 0,
    'quotes_acc_m'  => 0,
];

// ── Finance KPIs ─────────────────────────────────────────────
$fin = [
    'payables'       => 0,   // unpaid credit purchases to suppliers
    'expenses_mtd'   => 0,   // expenses this month
    'loan_balance'   => 0,   // total outstanding loan principal
    'stat_overdue'   => 0,   // overdue URA/NSSF count
    'payroll_net'    => 0,   // last payroll total net pay
    'employees'      => 0,   // active employees
];

$recent_leads    = [];
$recent_orders   = [];
$recent_payments = [];
$overdue_stat    = [];
$pending_payables = [];
$last_payroll = false;

if ($pdo) { try {
    $stats['clients']       = (int)$pdo->query("SELECT COUNT(*) FROM clients WHERE status='active'")->fetchColumn();
    $stats['new_leads']     = (int)$pdo->query("SELECT COUNT(*) FROM leads WHERE status='new'")->fetchColumn();
    $stats['active_orders'] = (int)$pdo->query("SELECT COUNT(*) FROM orders o WHERE " . ACTIVE_ORDERS)->fetchColumn();
    $stats['revenue_mtd']   = (float)$pdo->query("SELECT IFNULL(SUM(amount),0) FROM payments WHERE MONTH(payment_date)=MONTH(CURDATE()) AND YEAR(payment_date)=YEAR(CURDATE())")->fetchColumn();
    $stats['outstanding']   = (float)$pdo->query("SELECT IFNULL(SUM(total - amount_paid),0) FROM invoices i WHERE " . INVOICE_RECEIVABLES)->fetchColumn();
    foreach ($pdo->query("SELECT q.status, COUNT(*) n FROM quotations q WHERE " . QUOTES_THIS_MONTH . " GROUP BY q.status")->fetchAll() as $qr) {
        $stats['quotes_month'] += (int)$qr['n'];
        if ($qr['status'] === 'sent')     { $stats['quotes_sent_m'] = (int)$qr['n']; }
        if ($qr['status'] === 'accepted') { $stats['quotes_acc_m']  = (int)$qr['n']; }
    }

    $fin['payables']     = (float)$pdo->query("SELECT IFNULL(SUM(total - amount_paid),0) FROM purchases p WHERE p.payment_type='credit' AND " . CREDIT_PAYABLES)->fetchColumn();
    $fin['expenses_mtd'] = (float)$pdo->query("SELECT IFNULL(SUM(amount),0) FROM expenses WHERE MONTH(expense_date)=MONTH(CURDATE()) AND YEAR(expense_date)=YEAR(CURDATE())")->fetchColumn();
    $fin['loan_balance'] = (float)$pdo->query("SELECT IFNULL(SUM(principal - amount_repaid),0) FROM loans WHERE status='active'")->fetchColumn();
    $fin['stat_overdue'] = (int)$pdo->query("SELECT COUNT(*) FROM statutory_obligations o WHERE " . PAST_DUE_STATUTORY)->fetchColumn();
    $fin['employees']    = (int)$pdo->query("SELECT COUNT(*) FROM employees WHERE status='active'")->fetchColumn();

    $last_payroll = $pdo->query("SELECT id, total_net FROM payroll WHERE status='paid' ORDER BY pay_year DESC, pay_month DESC LIMIT 1")->fetch();
    $fin['payroll_net'] = $last_payroll ? (float)$last_payroll['total_net'] : 0;

    $recent_leads = $pdo->query(
        "SELECT l.*, c.name AS client_name
         FROM leads l LEFT JOIN clients c ON l.client_id = c.id
         ORDER BY l.created_at DESC LIMIT 6"
    )->fetchAll();

    $recent_orders = $pdo->query(
        "SELECT o.*, c.name AS client_name
         FROM orders o JOIN clients c ON o.client_id = c.id
         WHERE " . ACTIVE_ORDERS . "
         ORDER BY o.created_at DESC LIMIT 6"
    )->fetchAll();

    $recent_payments = $pdo->query(
        "SELECT p.*, c.name AS client_name, i.invoice_number
         FROM payments p
         JOIN clients c  ON p.client_id  = c.id
         JOIN invoices i ON p.invoice_id = i.id
         ORDER BY p.created_at DESC LIMIT 5"
    )->fetchAll();

    $overdue_stat = $pdo->query(
        "SELECT o.* FROM statutory_obligations o
         WHERE " . PAST_DUE_STATUTORY . "
         ORDER BY due_date ASC LIMIT 5"
    )->fetchAll();

    $pending_payables = $pdo->query(
        "SELECT p.*, s.name AS supplier_name
         FROM purchases p JOIN suppliers s ON p.supplier_id = s.id
         WHERE p.payment_type = 'credit' AND " . CREDIT_PAYABLES . "
         ORDER BY p.due_date ASC LIMIT 5"
    )->fetchAll();
} catch (PDOException $e) { error_log('Dashboard: ' . $e->getMessage()); } }

$month_names = ['','Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
$stat_labels = ['paye'=>'PAYE','vat'=>'VAT','withholding_tax'=>'WHT','nssf'=>'NSSF','local_service_tax'=>'LST','other'=>'Other'];
$kpi_class = 'bg-white rounded-xl p-4 border border-gray-100 shadow-sm hover:border-amber-200 hover:shadow-md transition-all block focus-visible:outline focus-visible:outline-2 focus-visible:outline-amber-500';
?>

<!-- ── Sales KPI Cards ──────────────────────────────────────── -->
<p class="text-xs font-semibold text-gray-400 uppercase tracking-wider mb-3">Sales Overview</p>
<div class="grid grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-4 mb-6">
  <?php
  $cards = [
    ['label'=>'Active Clients',    'value'=> $stats['clients'],       'icon'=>'👥', 'color'=>'bg-blue-50 text-blue-600',    'fmt'=>'int', 'link'=>'/crm/clients/?status=active'],
    ['label'=>'New Leads',         'value'=> $stats['new_leads'],     'icon'=>'📥', 'color'=>'bg-amber-50 text-amber-600',  'fmt'=>'int', 'link'=>'/crm/leads/?status=new'],
    ['label'=>'Active Orders',     'value'=> $stats['active_orders'], 'icon'=>'⚙️', 'color'=>'bg-purple-50 text-purple-600','fmt'=>'int', 'link'=>'/crm/orders/?status=active'],
    ['label'=>'Revenue This Month','sub'=>'Payments received, ' . this_month_label(), 'value'=> $stats['revenue_mtd'],   'icon'=>'💰', 'color'=>'bg-green-50 text-green-600',   'fmt'=>'money', 'link'=>'/crm/reports/?period=this_month#recent-payments'],
    ['label'=>'Receivables Due',   'value'=> $stats['outstanding'],   'icon'=>'⚠️', 'color'=>'bg-red-50 text-red-600',      'fmt'=>'money', 'link'=>'/crm/invoices/?status=outstanding'],
    ['label'=>'Quotations This Month','sub'=>$stats['quotes_sent_m'] . ' sent · ' . $stats['quotes_acc_m'] . ' accepted', 'value'=> $stats['quotes_month'], 'icon'=>'📄', 'color'=>'bg-indigo-50 text-indigo-600','fmt'=>'int', 'link'=>'/crm/quotes/?period=this_month'],
  ];
  foreach ($cards as $c):
    $display = $c['fmt'] === 'money' ? '<span class="text-xs font-semibold mr-1 opacity-70">UGX</span>' . number_format($c['value'], 0, '.', ',') : number_format($c['value']);
  ?>
  <a href="<?= htmlspecialchars($c['link']) ?>" class="<?= $kpi_class ?>">
    <div class="flex items-center gap-2 mb-2">
      <span class="text-lg"><?= $c['icon'] ?></span>
      <span class="text-xs text-gray-400 font-medium"><?= $c['label'] ?></span>
    </div>
    <p class="text-xl font-bold text-gray-900 whitespace-nowrap"><?= $display ?></p>
    <?php if (!empty($c['sub'])): ?><p class="text-[11px] text-gray-400 mt-1"><?= htmlspecialchars($c['sub']) ?></p><?php endif; ?>
  </a>
  <?php endforeach; ?>
</div>

<p class="text-xs text-gray-400 -mt-3 mb-6">Cards marked <strong>“This Month”</strong> cover the 1st of the month up to today (often written <em>MTD</em> — “Month To Date”). Click any card to see exactly which records are counted, and use <strong>Show all time</strong> there to see everything.</p>

<!-- ── Finance KPI Cards ─────────────────────────────────────── -->
<p class="text-xs font-semibold text-gray-400 uppercase tracking-wider mb-3">Financial Health</p>
<div class="grid grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-4 mb-6">
  <?php
  $fin_cards = [
    ['label'=>'Supplier Payables', 'value'=>$fin['payables'],     'icon'=>'🏭', 'color'=>'bg-orange-50 text-orange-600', 'fmt'=>'money', 'link'=>'/crm/purchases/?type=credit&status=outstanding'],
    ['label'=>'Expenses This Month','sub'=>this_month_label(), 'value'=>$fin['expenses_mtd'],  'icon'=>'💸', 'color'=>'bg-red-50 text-red-600',       'fmt'=>'money', 'link'=>'/crm/expenses/?month=' . date('Y-m')],
    ['label'=>'Loan Balance',      'value'=>$fin['loan_balance'],  'icon'=>'🏦', 'color'=>'bg-slate-50 text-slate-600',   'fmt'=>'money', 'link'=>'/crm/loans/?status=active'],
    ['label'=>'Tax Overdue',       'value'=>$fin['stat_overdue'],  'icon'=>'🏛️', 'color'=>$fin['stat_overdue']>0?'bg-red-50 text-red-600':'bg-green-50 text-green-600', 'fmt'=>'int',   'link'=>'/crm/statutory/?status=past_due&year=0'],
    ['label'=>'Active Employees',  'value'=>$fin['employees'],     'icon'=>'👤', 'color'=>'bg-teal-50 text-teal-600',     'fmt'=>'int',   'link'=>'/crm/employees/?status=active'],
    ['label'=>'Last Payroll Net',  'value'=>$fin['payroll_net'],   'icon'=>'💵', 'color'=>'bg-green-50 text-green-600',   'fmt'=>'money', 'link'=>$last_payroll ? '/crm/payroll/view?id=' . $last_payroll['id'] : '/crm/payroll/'],
  ];
  foreach ($fin_cards as $c):
    $display = $c['fmt'] === 'money' ? '<span class="text-xs font-semibold mr-1 opacity-70">UGX</span>' . number_format($c['value'], 0, '.', ',') : number_format($c['value']);
  ?>
  <a href="<?= htmlspecialchars($c['link']) ?>" class="<?= $kpi_class ?>">
    <div class="flex items-center gap-2 mb-2">
      <span class="text-lg"><?= $c['icon'] ?></span>
      <span class="text-xs text-gray-400 font-medium"><?= $c['label'] ?></span>
    </div>
    <p class="text-xl font-bold whitespace-nowrap <?= $c['color'] ?>"><?= $display ?></p>
    <?php if (!empty($c['sub'])): ?><p class="text-[11px] text-gray-400 mt-1"><?= htmlspecialchars($c['sub']) ?></p><?php endif; ?>
  </a>
  <?php endforeach; ?>
</div>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-5">

  <!-- Recent Leads -->
  <div class="xl:col-span-2 bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
    <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
      <h2 class="font-semibold text-gray-800">Recent Leads</h2>
      <a href="/crm/leads/" class="text-xs text-amber-600 hover:text-amber-700 font-medium">View all →</a>
    </div>
    <?php if (empty($recent_leads)): ?>
      <p class="text-gray-400 text-sm text-center py-10">No leads yet. They'll appear here when clients submit the contact form.</p>
    <?php else: ?>
      <div class="divide-y divide-gray-50">
        <?php foreach ($recent_leads as $lead): ?>
          <a href="/crm/leads/view?id=<?= $lead['id'] ?>"
             class="flex items-center gap-4 px-5 py-3.5 hover:bg-gray-50 transition-colors">
            <div class="w-8 h-8 rounded-full bg-slate-100 text-slate-600 flex items-center justify-center text-xs font-bold shrink-0">
              <?= strtoupper(substr($lead['name'], 0, 1)) ?>
            </div>
            <div class="flex-1 min-w-0">
              <p class="text-sm font-medium text-gray-900 truncate"><?= htmlspecialchars($lead['name']) ?></p>
              <p class="text-xs text-gray-400 truncate"><?= htmlspecialchars($lead['service_interest'] ?? '—') ?></p>
            </div>
            <div class="text-right shrink-0">
              <span class="inline-block text-xs px-2 py-0.5 rounded-full font-medium <?= lead_badge($lead['status']) ?>">
                <?= ucfirst($lead['status']) ?>
              </span>
              <p class="text-xs text-gray-400 mt-0.5"><?= date('d M', strtotime($lead['created_at'])) ?></p>
            </div>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <!-- Right column -->
  <div class="space-y-5">

    <!-- Active Orders -->
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
      <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
        <h2 class="font-semibold text-gray-800">Active Orders</h2>
        <a href="/crm/orders/?status=active" class="text-xs text-amber-600 hover:text-amber-700 font-medium">View all →</a>
      </div>
      <?php if (empty($recent_orders)): ?>
        <p class="text-gray-400 text-sm text-center py-8">No active orders.</p>
      <?php else: ?>
        <div class="divide-y divide-gray-50">
          <?php foreach ($recent_orders as $ord): ?>
            <a href="/crm/orders/view?id=<?= $ord['id'] ?>"
               class="flex items-center gap-3 px-5 py-3 hover:bg-gray-50 transition-colors">
              <div class="flex-1 min-w-0">
                <p class="text-sm font-medium text-gray-900 truncate"><?= htmlspecialchars($ord['order_number']) ?></p>
                <p class="text-xs text-gray-400 truncate"><?= htmlspecialchars($ord['client_name']) ?></p>
              </div>
              <span class="text-xs px-2 py-0.5 rounded-full font-medium shrink-0 <?= order_badge($ord['status']) ?>">
                <?= ucfirst(str_replace('_', ' ', $ord['status'])) ?>
              </span>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <!-- Recent Payments -->
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
      <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
        <h2 class="font-semibold text-gray-800">Recent Payments</h2>
        <a href="/crm/invoices/" class="text-xs text-amber-600 hover:text-amber-700 font-medium">Invoices →</a>
      </div>
      <?php if (empty($recent_payments)): ?>
        <p class="text-gray-400 text-sm text-center py-8">No payments recorded.</p>
      <?php else: ?>
        <div class="divide-y divide-gray-50">
          <?php foreach ($recent_payments as $pay): ?>
            <div class="flex items-center gap-3 px-5 py-3">
              <div class="flex-1 min-w-0">
                <p class="text-sm font-medium text-gray-900 truncate"><?= htmlspecialchars($pay['client_name']) ?></p>
                <p class="text-xs text-gray-400"><?= htmlspecialchars($pay['invoice_number']) ?></p>
              </div>
              <div class="text-right shrink-0">
                <p class="text-sm font-semibold text-green-600"><?= fmt_money($pay['amount']) ?></p>
                <p class="text-xs text-gray-400"><?= date('d M', strtotime($pay['payment_date'])) ?></p>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

  </div>
</div>

<!-- ── Finance Alerts Row ─────────────────────────────────────── -->
<?php if (!empty($overdue_stat) || !empty($pending_payables)): ?>
<div class="grid grid-cols-1 xl:grid-cols-2 gap-5 mt-5">

  <!-- Overdue URA / NSSF -->
  <?php if (!empty($overdue_stat)): ?>
  <div class="bg-white rounded-xl border border-red-100 shadow-sm overflow-hidden">
    <div class="flex items-center justify-between px-5 py-4 border-b border-red-100 bg-red-50">
      <h2 class="font-semibold text-red-700">⚠ Overdue Tax / NSSF</h2>
      <a href="/crm/statutory/?status=past_due&amp;year=0" class="text-xs text-red-600 hover:text-red-700 font-medium">View all →</a>
    </div>
    <div class="divide-y divide-gray-50">
      <?php foreach ($overdue_stat as $ob): ?>
        <div class="flex items-center gap-3 px-5 py-3">
          <div class="flex-1 min-w-0">
            <p class="text-sm font-medium text-gray-900">
              <?= $stat_labels[$ob['type']] ?? strtoupper($ob['type']) ?> —
              <?= $month_names[$ob['period_month']] ?> <?= $ob['period_year'] ?>
            </p>
            <p class="text-xs text-red-500">Due <?= date('d M Y', strtotime($ob['due_date'])) ?></p>
          </div>
          <div class="text-right shrink-0">
            <p class="text-sm font-semibold text-red-600"><?= fmt_money($ob['amount_due'] - $ob['amount_paid']) ?></p>
            <a href="/crm/statutory/pay?id=<?= $ob['id'] ?>" class="text-xs text-amber-600 hover:text-amber-700 font-medium">Pay →</a>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

  <!-- Pending Supplier Payables -->
  <?php if (!empty($pending_payables)): ?>
  <div class="bg-white rounded-xl border border-orange-100 shadow-sm overflow-hidden">
    <div class="flex items-center justify-between px-5 py-4 border-b border-orange-100 bg-orange-50">
      <h2 class="font-semibold text-orange-700">🏭 Supplier Payables</h2>
      <a href="/crm/purchases/?type=credit&amp;status=outstanding" class="text-xs text-orange-600 hover:text-orange-700 font-medium">View all →</a>
    </div>
    <div class="divide-y divide-gray-50">
      <?php foreach ($pending_payables as $p): ?>
        <div class="flex items-center gap-3 px-5 py-3">
          <div class="flex-1 min-w-0">
            <p class="text-sm font-medium text-gray-900 truncate"><?= htmlspecialchars($p['supplier_name']) ?></p>
            <p class="text-xs text-gray-400 font-mono"><?= htmlspecialchars($p['purchase_number']) ?>
              <?php if ($p['due_date']): ?>
                · Due <?= date('d M', strtotime($p['due_date'])) ?>
              <?php endif; ?>
            </p>
          </div>
          <div class="text-right shrink-0">
            <p class="text-sm font-semibold text-orange-600"><?= fmt_money($p['total'] - $p['amount_paid']) ?></p>
            <a href="/crm/purchases/view?id=<?= $p['id'] ?>" class="text-xs text-amber-600 hover:text-amber-700 font-medium">Pay →</a>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

</div>
<?php endif; ?>

<?php require_once __DIR__ . '/partials/footer.php'; ?>
