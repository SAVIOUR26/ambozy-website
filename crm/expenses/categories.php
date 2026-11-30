<?php
require_once __DIR__ . '/../partials/bootstrap.php';

if ($pdo) { ensure_home_expense_categories($pdo); }

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo) {
    if (!csrf_valid()) { flash('error', 'Session expired — please try again.'); redirect('/crm/expenses/categories'); }
    $act = $_POST['action'] ?? '';
    try {
        if ($act === 'add') {
            $group = trim($_POST['group'] ?? '');
            if ($group === '__new') { $group = trim($_POST['new_group'] ?? ''); }
            $item  = trim($_POST['name'] ?? '');
            $item  = trim(str_replace(EXPENSE_GROUP_SEP, ' - ', $item));
            $group = trim(str_replace(EXPENSE_GROUP_SEP, ' - ', $group));
            if ($item === '' && $group === '') { $errors['name'] = 'Type a category name.'; }
            else {
                $full = ($group !== '' && $item !== '') ? $group . EXPENSE_GROUP_SEP . $item : ($item !== '' ? $item : $group);
                $full = mb_substr($full, 0, 80);
                $ex = $pdo->prepare("SELECT id FROM expense_categories WHERE LOWER(name) = LOWER(?)");
                $ex->execute([$full]);
                if ($ex->fetchColumn()) { $errors['name'] = '“' . htmlspecialchars($full) . '” already exists.'; }
                else {
                    $pdo->prepare("INSERT INTO expense_categories (name) VALUES (?)")->execute([$full]);
                    flash('success', 'Category added.');
                    redirect('/crm/expenses/categories');
                }
            }
        } elseif (in_array($act, ['toggle', 'delete'], true)) {
            $cid = (int)($_POST['id'] ?? 0);
            if ($act === 'toggle') {
                $pdo->prepare("UPDATE expense_categories SET is_active = 1 - is_active WHERE id = ?")->execute([$cid]);
                flash('success', 'Category updated.');
            } else {
                $n = $pdo->prepare("SELECT COUNT(*) FROM expenses WHERE category_id = ?");
                $n->execute([$cid]);
                if ((int)$n->fetchColumn() > 0) {
                    flash('error', 'That category already has expenses recorded under it, so it cannot be deleted. Hide it instead.');
                } else {
                    $pdo->prepare("DELETE FROM expense_categories WHERE id = ?")->execute([$cid]);
                    flash('success', 'Category deleted.');
                }
            }
            redirect('/crm/expenses/categories');
        }
    } catch (Throwable $e) {
        error_log('Expense categories: ' . $e->getMessage());
        $errors['name'] = 'Could not save the category. Please try again.';
    }
}

$cats = [];
if ($pdo) {
    $cats = $pdo->query(
        "SELECT c.*, (SELECT COUNT(*) FROM expenses e WHERE e.category_id = c.id) AS uses
         FROM expense_categories c ORDER BY c.name"
    )->fetchAll();
}
$groups = [];
foreach ($cats as $c) {
    $pos = strpos($c['name'], EXPENSE_GROUP_SEP);
    $g = $pos === false ? 'General' : substr($c['name'], 0, $pos);
    $c['label'] = $pos === false ? $c['name'] : substr($c['name'], $pos + strlen(EXPENSE_GROUP_SEP));
    $groups[$g][] = $c;
}
ksort($groups);
$group_names = array_values(array_filter(array_keys($groups), fn($g) => $g !== 'General'));

$page_title = 'Expense Categories';
$active_nav = 'expenses';
require_once __DIR__ . '/../partials/header.php';
?>

<div class="max-w-3xl">
  <div class="mb-5">
    <a href="/crm/expenses/" class="text-sm text-gray-400 hover:text-gray-600 flex items-center gap-1">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
      Back to Expenses
    </a>
  </div>

  <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-6 mb-5" x-data="{ g: '' }">
    <h2 class="font-semibold text-gray-800">Add a category</h2>
    <p class="text-xs text-gray-400 mt-0.5">Put it inside a group (for example <strong>Home</strong> › Food) or leave the group empty for a normal category.</p>
    <form method="POST" class="mt-4 grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add">
      <div>
        <label class="block text-xs font-medium text-gray-600 mb-1">Group</label>
        <select name="group" x-model="g" class="w-full border border-gray-200 rounded-lg px-3 py-2.5 text-sm focus:outline-none focus:border-amber-400">
          <option value="">— No group —</option>
          <?php foreach ($group_names as $g): ?><option value="<?= htmlspecialchars($g) ?>"><?= htmlspecialchars($g) ?></option><?php endforeach; ?>
          <option value="__new">＋ New group…</option>
        </select>
        <input x-show="g === '__new'" x-cloak type="text" name="new_group" placeholder="Group name, e.g. Home" class="mt-2 w-full border border-gray-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-amber-400">
      </div>
      <div>
        <label class="block text-xs font-medium text-gray-600 mb-1">Category name</label>
        <input type="text" name="name" placeholder="e.g. Food" maxlength="60" class="w-full border <?= isset($errors['name']) ? 'border-red-400' : 'border-gray-200' ?> rounded-lg px-3 py-2.5 text-sm focus:outline-none focus:border-amber-400">
      </div>
      <button type="submit" class="bg-amber-500 hover:bg-amber-400 text-white font-semibold text-sm px-5 py-2.5 rounded-lg transition-colors">Add</button>
    </form>
    <?php if (isset($errors['name'])): ?><p class="text-red-500 text-xs mt-2"><?= $errors['name'] ?></p><?php endif; ?>
  </div>

  <?php foreach ($groups as $g => $items): ?>
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden mb-4">
      <div class="px-5 py-3 bg-gray-50 border-b border-gray-100 text-xs font-semibold text-gray-500 uppercase tracking-wider"><?= htmlspecialchars($g) ?></div>
      <?php foreach ($items as $c): ?>
        <div class="px-5 py-3 flex items-center justify-between gap-3 border-b border-gray-50 last:border-0">
          <div class="<?= $c['is_active'] ? '' : 'opacity-50' ?>">
            <span class="text-sm font-medium text-gray-900"><?= htmlspecialchars($c['label']) ?></span>
            <span class="text-xs text-gray-400 ml-2"><?= (int)$c['uses'] ?> expense<?= (int)$c['uses'] === 1 ? '' : 's' ?><?= $c['is_active'] ? '' : ' · hidden' ?></span>
          </div>
          <div class="flex items-center gap-2">
            <form method="POST" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
              <button class="text-xs text-gray-500 hover:text-amber-600 px-2 py-1 rounded hover:bg-amber-50"><?= $c['is_active'] ? 'Hide' : 'Show' ?></button></form>
            <form method="POST" class="inline" onsubmit="return confirm('Delete this category?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
              <button class="text-xs text-gray-500 hover:text-red-600 px-2 py-1 rounded hover:bg-red-50">Delete</button></form>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endforeach; ?>
</div>

<?php require_once __DIR__ . '/../partials/footer.php'; ?>
