<?php
require_once __DIR__ . '/../partials/bootstrap.php';
require_once __DIR__ . '/../../includes/crm_delivery.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { redirect('/crm/clients/'); }
if (!csrf_valid()) { flash('error', 'Session expired — please try again.'); redirect('/crm/clients/'); }

$id = (int)($_POST['id'] ?? 0);
if ($pdo && $id > 0) {
    try {
        $pdo->beginTransaction();
        $client = lock_crm_record($pdo, 'clients', $id);
        if (!$client) {
            $pdo->rollBack();
            flash('error', 'Client not found.');
            redirect('/crm/clients/');
        }

        // Anything that still points at this client blocks the delete, so records are never left orphaned.
        $used = [];
        foreach (['quotations' => 'quotation(s)', 'orders' => 'order(s)', 'invoices' => 'invoice(s)'] as $tbl => $label) {
            $c = $pdo->prepare("SELECT COUNT(*) FROM `$tbl` WHERE client_id = ?");
            $c->execute([$id]);
            if ($n = (int)$c->fetchColumn()) { $used[] = "$n $label"; }
        }
        if (has_delivery_reference($pdo, 'client_id', $id)) {
            $c = $pdo->prepare("SELECT COUNT(*) FROM delivery_notes WHERE client_id = ?");
            $c->execute([$id]);
            $used[] = (int)$c->fetchColumn() . ' delivery note(s)';
        }
        if ($used) {
            $pdo->rollBack();
            flash('error', unclean($client['name']) . ' has ' . implode(', ', $used) . ' and cannot be deleted. Edit the client and set the status to Inactive instead, or delete those documents first.');
            redirect("/crm/clients/view?id=$id");
        }

        // leads.client_id is cleared automatically (ON DELETE SET NULL)
        $pdo->prepare('DELETE FROM clients WHERE id = ?')->execute([$id]);
        log_activity($pdo, 'client_deleted', "Client {$client['code']} — " . unclean($client['name']) . ' deleted.', 'client', null);
        $pdo->commit();
        flash('success', "Client {$client['code']} deleted.");
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('Client delete: ' . $e->getMessage());
        flash('error', 'Could not delete the client.');
    }
} else {
    flash('error', $pdo ? 'Client not found.' : 'Database unavailable. Please try again.');
}
redirect('/crm/clients/');
