<?php
require_once __DIR__ . '/../partials/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { redirect('/crm/leads/'); }
if (!csrf_valid()) { flash('error', 'Session expired — please try again.'); redirect('/crm/leads/'); }

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
if ($pdo && $id > 0) {
    try {
        $pdo->beginTransaction();
        $lead = lock_crm_record($pdo, 'leads', $id);
        if (!$lead) {
            $pdo->rollBack();
            flash('error', 'Lead not found.');
            redirect('/crm/leads/');
        }

        $quotes = $pdo->prepare('SELECT 1 FROM quotations WHERE lead_id = ? LIMIT 1');
        $quotes->execute([$id]);
        if ($lead['client_id'] || $lead['converted_at'] || $quotes->fetchColumn()) {
            $pdo->rollBack();
            flash('error', 'This lead has been converted to a client or is linked to a quotation and cannot be deleted.');
            redirect("/crm/leads/view?id=$id");
        }

        $pdo->prepare('DELETE FROM leads WHERE id = ?')->execute([$id]);
        $ref = $lead['ref'];
        log_activity($pdo, 'lead_deleted', "Lead $ref deleted.", 'lead', $id);
        $pdo->commit();
        flash('success', "Lead $ref deleted.");
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('Lead delete: ' . $e->getMessage());
        flash('error', 'Could not delete the lead.');
    }
} else {
    flash('error', $pdo ? 'Lead not found.' : 'Database unavailable. Please try again.');
}
redirect('/crm/leads/');
