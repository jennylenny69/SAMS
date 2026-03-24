<?php
// File: /modules/admin/inventory.php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole('admin');
$user = currentUser();
$pdo  = getDBConnection();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_item') {
        $name     = trim($_POST['item_name'] ?? '');
        $cat      = trim($_POST['category'] ?? '');
        $qty      = (int)($_POST['quantity'] ?? 0);
        $reorder  = (int)($_POST['reorder_level'] ?? 5);
        $unit     = trim($_POST['unit'] ?? 'pcs');
        $location = trim($_POST['location'] ?? '');
        if (empty($name)) $errors[] = 'Item name required.';
        if (empty($errors)) {
            $pdo->prepare("INSERT INTO inventory (item_name,category,quantity,reorder_level,unit,location) VALUES (?,?,?,?,?,?)")
                ->execute([$name,$cat,$qty,$reorder,$unit,$location]);
            logAction('Add inventory item', 'admin', "Item: $name");
            setFlash('success', "Item '$name' added.");
        }
    }

    if ($action === 'update_stock') {
        $itemId = (int)($_POST['item_id'] ?? 0);
        $qty    = (int)($_POST['quantity'] ?? 0);
        if ($itemId && $qty >= 0) {
            $pdo->prepare("UPDATE inventory SET quantity=? WHERE id=?")->execute([$qty, $itemId]);
            logAction('Update stock', 'admin', "Item #$itemId qty=$qty");
            setFlash('success', 'Stock updated.');
        }
    }

    if ($action === 'delete_item') {
        $itemId = (int)($_POST['item_id'] ?? 0);
        if ($itemId) {
            $pdo->prepare("DELETE FROM inventory WHERE id=?")->execute([$itemId]);
            logAction('Delete item', 'admin', "Item #$itemId deleted");
            setFlash('success', 'Item deleted.');
        }
    }

    redirect(BASE_URL . '/modules/admin/inventory.php');
}

$items    = $pdo->query("SELECT * FROM inventory ORDER BY item_name")->fetchAll();
$lowStock = array_filter($items, fn($i) => $i['quantity'] <= $i['reorder_level']);
$pending  = $pdo->query("SELECT COUNT(*) FROM inventory_requests WHERE status='pending'")->fetchColumn();

$pageTitle = 'Inventory Management';
include __DIR__ . '/../../includes/header.php';
?>
<div class="app-wrapper">
<?php include __DIR__ . '/../../layouts/admin_sidebar.php'; ?>
<div class="main-content">
    <div class="topbar"><button class="topbar-menu-btn">☰</button><div class="topbar-title">Inventory Management</div></div>
    <main class="content">
        <?= showFlash() ?>
        <?php if ($errors): ?><div class="alert alert-error"><?php foreach($errors as $e) echo e($e).'<br>'; ?></div><?php endif; ?>

        <div class="page-header">
            <div class="page-header-left"><h1>Inventory</h1><p>Manage stock levels for maintenance supplies</p></div>
            <div style="display:flex;gap:8px">
                <?php if ($pending > 0): ?>
                <a href="<?= BASE_URL ?>/modules/admin/inventory_requests.php" class="btn btn-warning">
                    📦 Staff Requests (<?= $pending ?> pending)
                </a>
                <?php else: ?>
                <a href="<?= BASE_URL ?>/modules/admin/inventory_requests.php" class="btn btn-secondary">
                    📦 Staff Requests
                </a>
                <?php endif; ?>
                <button class="btn btn-primary" data-modal="addItemModal">➕ Add Item</button>
            </div>
        </div>

        <?php if (!empty($lowStock)): ?>
        <div class="alert alert-warning">
            ⚠️ <strong><?= count($lowStock) ?> item(s)</strong> at or below reorder level:
            <?= implode(', ', array_map(fn($i) => '<strong>'.e($i['item_name']).'</strong> ('.$i['quantity'].')', array_slice($lowStock,0,5))) ?>
        </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header"><h3>Inventory Items (<?= count($items) ?>)</h3></div>
            <div class="card-body" style="padding-bottom:0">
                <div class="table-controls">
                    <div class="search-box">
                        <span>🔍</span>
                        <input type="text" placeholder="Search items..." data-search-table="inventoryTable">
                    </div>
                </div>
            </div>
            <div class="table-wrapper">
            <table class="table" id="inventoryTable">
                <thead><tr><th data-sort>Item</th><th data-sort>Category</th><th>Quantity</th><th>Unit</th><th data-sort>Reorder At</th><th>Location</th><th>Stock Status</th><th>Actions</th></tr></thead>
                <tbody>
                <?php foreach ($items as $item): ?>
                <?php
                $stockStatus = $item['quantity'] == 0 ? 'empty' : ($item['quantity'] <= $item['reorder_level'] ? 'low' : 'ok');
                $stockLabel  = $stockStatus === 'empty' ? 'Out of Stock' : ($stockStatus === 'low' ? 'Low Stock' : 'In Stock');
                ?>
                <tr>
                    <td><strong><?= e($item['item_name']) ?></strong></td>
                    <td><span class="chip"><?= e($item['category']) ?></span></td>
                    <td>
                        <form method="POST" style="display:flex;gap:6px;align-items:center" onsubmit="return confirm('Update stock quantity for <?= e(addslashes($item['item_name'])) ?>?')">
                            <input type="hidden" name="action" value="update_stock">
                            <input type="hidden" name="item_id" value="<?= $item['id'] ?>">
                            <input type="number" name="quantity" value="<?= $item['quantity'] ?>" min="0"
                                   class="form-control" style="width:80px;padding:4px 8px">
                            <button type="submit" class="btn btn-sm btn-secondary">Update</button>
                        </form>
                    </td>
                    <td><?= e($item['unit']) ?></td>
                    <td><?= $item['reorder_level'] ?></td>
                    <td><?= e($item['location'] ?? '—') ?></td>
                    <td><span class="stock-badge stock-<?= $stockStatus ?>"><?= $stockLabel ?></span></td>
                    <td>
                        <form method="POST" style="display:inline">
                            <input type="hidden" name="action" value="delete_item">
                            <input type="hidden" name="item_id" value="<?= $item['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-danger"
                                data-confirm="Delete '<?= e($item['item_name']) ?>'? This cannot be undone.">Delete</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </div>
    </main>
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</div>
</div>

<!-- Add Item Modal -->
<div class="modal-overlay" id="addItemModal">
    <div class="modal">
        <div class="modal-header"><h3>Add Inventory Item</h3><button class="modal-close">×</button></div>
        <div class="modal-body">
            <form method="POST">
                <input type="hidden" name="action" value="add_item">
                <div class="form-group"><label class="form-label">Item Name <span class="required">*</span></label><input type="text" name="item_name" class="form-control" required></div>
                <div class="form-row cols-2">
                    <div class="form-group"><label class="form-label">Category</label><input type="text" name="category" class="form-control" placeholder="e.g. Electrical"></div>
                    <div class="form-group"><label class="form-label">Location</label><input type="text" name="location" class="form-control" placeholder="e.g. Store Room A"></div>
                </div>
                <div class="form-row cols-3">
                    <div class="form-group"><label class="form-label">Quantity</label><input type="number" name="quantity" class="form-control" min="0" value="0"></div>
                    <div class="form-group"><label class="form-label">Reorder At</label><input type="number" name="reorder_level" class="form-control" min="0" value="5"></div>
                    <div class="form-group">
                        <label class="form-label">Unit</label>
                        <select name="unit" class="form-control">
                            <option>pcs</option><option>meters</option><option>bags</option><option>liters</option><option>kg</option><option>boxes</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer" style="padding:0;border:0;margin-top:12px">
                    <button type="button" class="btn btn-secondary modal-close">Cancel</button>
                    <button type="submit" class="btn btn-primary" onclick="return confirm('Add this item to inventory?')">Add Item</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script src="<?= BASE_URL ?>/assets/js/script.js"></script>
