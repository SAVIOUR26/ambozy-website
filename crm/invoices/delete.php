<?php
require_once __DIR__ . '/../partials/bootstrap.php';
require_once __DIR__ . '/../../includes/crm_delivery.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { redirect('/crm/invoices/'); }
if (!csrf_valid()) { flash('error', 'Session expired — please try again.'); redirect('/crm/invoices/'); }

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
if ($pdo && $id > 0) {
    try {
        $pdo->beginTransaction();
        $invoice = lock_crm_record($pdo, 'invoices', $id);
        if (!$invoice) {
            $pdo->rollBack();
            flash('error', 'Invoice not found.');
            redirect('/crm/invoices/');
        }

        $payments = $pdo->prepare('SELECT 1 FROM payments WHERE invoice_id = ? LIMIT 1');
        $payments->execute([$id]);
        if (!invoice_can_be_deleted($invoice) || $payments->fetchColumn()) {
            $pdo->rollBack();
            flash('error', 'Invoices with recorded payments or a paid or partially paid status cannot be deleted.');
            redirect("/crm/invoices/view?id=$id");
        }
        if (has_delivery_reference($pdo, 'invoice_id', $id)) {
            $pdo->rollBack();
            flash('error', 'This invoice is linked to a delivery note and cannot be deleted.');
            redirect("/crm/invoices/view?id=$id");
        }

        $pdo->prepare('DELETE FROM invoices WHERE id = ?')->execute([$id]);
        $number = $invoice['invoice_number'];
        log_activity($pdo, 'invoice_deleted', "Invoice $number deleted.", 'invoice', $id);
        $pdo->commit();
        flash('success', "Invoice $number deleted.");
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('Invoice delete: ' . $e->getMessage());
        flash('error', 'Could not delete the invoice.');
    }
} else {
    flash('error', $pdo ? 'Invoice not found.' : 'Database unavailable. Please try again.');
}
redirect('/crm/invoices/');
