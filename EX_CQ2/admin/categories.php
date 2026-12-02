<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

require_admin();
$pdo = db();

$editCat = null;
$editId = (int) ($_GET['edit'] ?? 0);
if ($editId > 0) {
    $eStmt = $pdo->prepare('SELECT id, name, slug, description FROM categories WHERE id = :id LIMIT 1');
    $eStmt->execute(['id' => $editId]);
    $editCat = $eStmt->fetch();
}

// Handle Add / Edit Category
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_category') {
    require_csrf();
    $catId = (int) ($_POST['category_id'] ?? 0);
    $name = trim((string) ($_POST['name'] ?? ''));
    $desc = trim((string) ($_POST['description'] ?? ''));
    $slug = slugify($name);

    if ($name === '') {
        flash_set('error', 'Category name cannot be empty.');
    } else {
        try {
            if ($catId > 0) {
                // Update
                $stmt = $pdo->prepare('UPDATE categories SET name = :name, slug = :slug, description = :desc WHERE id = :id');
                $stmt->execute(['name' => $name, 'slug' => $slug, 'desc' => $desc, 'id' => $catId]);
                flash_set('success', 'Subject category updated successfully.');
            } else {
                // Insert
                $stmt = $pdo->prepare('INSERT INTO categories (name, slug, description) VALUES (:name, :slug, :desc)');
                $stmt->execute(['name' => $name, 'slug' => $slug, 'desc' => $desc]);
                flash_set('success', 'New subject category added.');
            }
        } catch (Throwable $e) {
            flash_set('error', 'Failed to save category (name or slug may already exist).');
        }
    }
    redirect('admin/categories.php');
}

// Handle Delete Category Safely
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_category') {
    require_csrf();
    $catId = (int) ($_POST['category_id'] ?? 0);

    if ($catId > 0) {
        try {
            // Check if questions are linked
            $checkStmt = $pdo->prepare('SELECT COUNT(*) FROM questions WHERE category_id = :id');
            $checkStmt->execute(['id' => $catId]);
            $count = (int) $checkStmt->fetchColumn();

            if ($count > 0) {
                flash_set('error', "Cannot delete category: {$count} questions are currently linked to this subject. Please reassign or delete those questions first.");
            } else {
                $delStmt = $pdo->prepare('DELETE FROM categories WHERE id = :id');
                $delStmt->execute(['id' => $catId]);
                flash_set('success', 'Category deleted.');
            }
        } catch (Throwable $e) {
            flash_set('error', 'Error deleting category: ' . $e->getMessage());
        }
    }
    redirect('admin/categories.php');
}

// Fetch all categories
$categories = [];
try {
    $stmt = $pdo->query(
        'SELECT 
            c.id, c.name, c.slug, c.description, c.created_at,
            COUNT(q.id) as question_count
         FROM categories c
         LEFT JOIN questions q ON c.id = q.category_id
         GROUP BY c.id, c.name, c.slug, c.description, c.created_at
         ORDER BY c.name ASC'
    );
    $categories = $stmt->fetchAll();
} catch (Throwable $e) {
    flash_set('error', 'Error loading categories: ' . $e->getMessage());
}

$adminActive = 'categories';
$title = 'Manage Categories · Admin Q2';
require __DIR__ . '/../includes/header.php';
?>

<div class="wrap admin-container">
    <?= flash_render() ?>

    <div class="admin-grid">
        <!-- 1. ADMIN SIDEBAR -->
        <?php require __DIR__ . '/../includes/admin-sidebar.php'; ?>

        <!-- 2. MAIN CONTENT -->
        <main id="main">
            <div style="margin-bottom:20px;">
                <h1 style="font-size:24px;font-weight:850;margin:0 0 4px;">Subject Categories Management</h1>
                <p style="color:var(--text-muted);font-size:13px;margin:0;">
                    Manage academic categories and course disciplines where students post and tag their queries.
                </p>
            </div>

            <!-- Add / Edit Form Card -->
            <div id="add-category" class="form-card" style="margin-bottom:20px;background:#F9FAFB;">
                <h3 style="font-size:16px;font-weight:750;margin:0 0 14px;">
                    <?= $editCat ? ('Edit Category: ' . e($editCat['name'])) : 'Add New Subject Category' ?>
                </h3>

                <form method="POST" action="" style="display:grid;grid-template-columns:1fr 1.5fr auto;gap:12px;align-items:flex-end;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save_category">
                    <input type="hidden" name="category_id" value="<?= (int) ($editCat['id'] ?? 0) ?>">

                    <div>
                        <label style="font-size:12px;font-weight:700;">Category Name</label>
                        <input type="text" name="name" placeholder="e.g. Operating Systems" value="<?= e($editCat['name'] ?? '') ?>" required>
                    </div>

                    <div>
                        <label style="font-size:12px;font-weight:700;">Description</label>
                        <input type="text" name="description" placeholder="Process management, memory paging, file systems..." value="<?= e($editCat['description'] ?? '') ?>">
                    </div>

                    <div style="display:flex;gap:6px;">
                        <button type="submit" class="button primary compact" style="height:44px;">
                            <?= $editCat ? 'Update' : '+ Add' ?>
                        </button>
                        <?php if ($editCat): ?>
                            <a href="categories.php" class="button secondary compact" style="height:44px;display:grid;place-items:center;">Cancel</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!-- Categories Table -->
            <div class="table-card">
                <div class="table-header">
                    <h2>Active Subject Disciplines (<?= count($categories) ?>)</h2>
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Subject Name</th>
                                <th>URL Slug</th>
                                <th>Description</th>
                                <th>Questions Linked</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($categories as $c): ?>
                                <tr>
                                    <td><strong><?= e($c['name']) ?></strong></td>
                                    <td><code><?= e($c['slug']) ?></code></td>
                                    <td><?= e(truncate($c['description'] ?: 'None', 50)) ?></td>
                                    <td>
                                        <span class="tag-label"><?= (int) $c['question_count'] ?></span>
                                    </td>
                                    <td>
                                        <div style="display:flex;gap:6px;">
                                            <a href="categories.php?edit=<?= (int) $c['id'] ?>" class="button secondary compact" style="font-size:11px;padding:4px 8px;">
                                                Edit
                                            </a>

                                            <form method="POST" action="" style="display:inline;" onsubmit="return confirm('Delete category <?= e($c['name']) ?>?');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="delete_category">
                                                <input type="hidden" name="category_id" value="<?= (int) $c['id'] ?>">
                                                <button type="submit" class="button danger compact" style="font-size:11px;padding:4px 8px;" <?= ((int)$c['question_count'] > 0) ? 'title="Contains linked questions"' : '' ?>>
                                                    Delete
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
