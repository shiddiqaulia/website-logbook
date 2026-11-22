<?php
if (!isset($user, $entry)) { http_response_code(404); exit; }
if (!$isAdmin) return;
?>
<div class="actions">
    <a href="<?= e($returnUrl . '&edit=' . $entry['id']) ?>">Edit</a>
    <form method="post" action="<?= e($returnUrl) ?>" data-delete>
        <input type="hidden" name="token" value="<?= e($_SESSION['token']) ?>">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="id" value="<?= (int)$entry['id'] ?>">
        <button class="delete" type="submit">Hapus</button>
    </form>
</div>
