<?php
require_once __DIR__ . '/../partials/bootstrap.php';
require_once __DIR__ . '/../../includes/crm_delivery.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { redirect('/crm/quotes/'); }
if (!csrf_valid()) { flash('error', 'Session expired — please try again.'); redirect('/crm/quotes/'); }

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
if ($pdo && $id > 0) {
    try {
        $pdo->beginTransaction();
        $quote = lock_crm_record($pdo, 'quotations', $id);
        if (!$quote) {
            $pdo->rollBack();
            flash('error', 'Quotation not found.');
            redirect('/crm/quotes/');
        }

        $links = $pdo->prepare("SELECT EXISTS (SELECT 1 FROM orders WHERE quotation_id = ?)
            OR EXISTS (SELECT 1 FROM invoices WHERE quotation_id = ?)");
        $links->execute([$id, $id]);
        if ($links->fetchColumn() || has_delivery_reference($pdo, 'quotation_id', $id)) {
            $pdo->rollBack();
            flash('error', 'This quotation is linked to an order, invoice or delivery note and cannot be deleted.');
            redirect("/crm/quotes/view?id=$id");
        }

        $pdo->prepare('DELETE FROM quotations WHERE id = ?')->execute([$id]);
        $number = $quote['quote_number'];
        log_activity($pdo, 'quote_deleted', "Quotation $number deleted.", 'quotation', $id);
        $pdo->commit();
        flash('success', "Quotation $number deleted.");
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('Quotation delete: ' . $e->getMessage());
        flash('error', 'Could not delete the quotation.');
    }
} else {
    flash('error', $pdo ? 'Quotation not found.' : 'Database unavailable. Please try again.');
}
redirect('/crm/quotes/');
