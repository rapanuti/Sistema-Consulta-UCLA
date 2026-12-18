<?php
/** Aval o rechazo de diplomas por un usuario de la aliada. Cada decisión queda registrada y no se modifica. */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$back = 'PHP/Partner_Endorsements.php';
$roles = require_partner_user();
require_post_with_csrf($back);

$action = input('action');
$reason = trim(preg_replace('/\s+/', ' ', input('reason')));
$posted = is_array($_POST['drafts'] ?? null) ? $_POST['drafts'] : [];
$ids = array_values(array_unique(array_map('intval', array_filter($posted, fn ($v) => is_string($v) && ctype_digit($v)))));
$endorserOf = array_keys(array_filter($roles, fn ($r) => $r === 'endorser'));

if (!in_array($action, ['approve', 'reject'], true) || !$ids) {
    flash('error', 'Seleccione al menos un diploma.');
    redirect($back);
}
if ($action === 'reject' && (mb_strlen($reason) < 5 || mb_strlen($reason) > 500)) {
    flash('error', 'Para rechazar, escriba el motivo (de 5 a 500 caracteres): la UCLA lo necesita para corregir.');
    redirect($back);
}
if (!$endorserOf) {
    flash('error', 'Su usuario puede consultar, pero no avalar.');
    redirect($back);
}

try {
    $count = with_transaction(function () use ($ids, $action, $reason, $endorserOf): int {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $drafts = db_all("SELECT id, endorsing_partner_id FROM certificate_drafts WHERE id IN ($in) AND status = 'pending_endorsement' FOR UPDATE", $ids);
        $decision = $action === 'approve' ? 'approved' : 'rejected';
        $count = 0;
        foreach ($drafts as $d) {
            if (!in_array((int) $d['endorsing_partner_id'], $endorserOf, true)) {
                continue;
            }
            db_run(
                'INSERT INTO certificate_endorsements (draft_id, partner_id, user_id, decision, reason) VALUES (?, ?, ?, ?, ?)',
                [$d['id'], $d['endorsing_partner_id'], $_SESSION['Id_User'], $decision, $decision === 'rejected' ? $reason : null]
            );
            db_run('UPDATE certificate_drafts SET status = ?, updated_by = ? WHERE id = ?', [$decision === 'approved' ? 'ready' : 'rejected', $_SESSION['Id_User'], $d['id']]);
            audit($decision === 'approved' ? 'endorse' : 'reject', 'certificate_drafts', $d['id'], ['status' => 'pending_endorsement'], ['decision' => $decision, 'reason' => $decision === 'rejected' ? $reason : null]);
            $count++;
        }
        return $count;
    });
} catch (Throwable $error) {
    fail($error, 'No se pudo registrar la decisión. No se guardó nada.', $back);
}

if ($count === 0) {
    flash('error', 'Ninguno de los diplomas seleccionados estaba esperando su aval.');
} else {
    flash('success', $action === 'approve' ? "Avalados $count diploma(s). La UCLA ya puede emitirlos." : "Rechazados $count diploma(s). La UCLA verá el motivo.");
}
redirect($back);
