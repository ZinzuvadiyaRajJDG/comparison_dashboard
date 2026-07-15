<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/layout.php';

requireAdmin();
$db = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'add_client') {
            $name = trim($_POST['name'] ?? '');
            $username = trim($_POST['username'] ?? '');
            $password = $_POST['password'] ?? '';
            $email = trim($_POST['email'] ?? '');
            $website = trim($_POST['website'] ?? '');

            if ($name === '' || $username === '' || $password === '') {
                throw new Exception('Client name, username, and password are required.');
            }

            $db->beginTransaction();
            $stmt = $db->prepare("INSERT INTO users (username, password, full_name, email, role) VALUES (?, ?, ?, ?, 'client')");
            $stmt->execute([$username, password_hash($password, PASSWORD_DEFAULT), $name, $email]);
            $userId = (int)$db->lastInsertId();

            $stmt = $db->prepare("INSERT INTO clients (user_id, name, slug, website) VALUES (?, ?, ?, ?)");
            $stmt->execute([$userId, $name, slugify($name), $website]);
            $db->commit();
            setFlash('success', 'Client created.');
        }

        if ($action === 'add_competitor') {
            $clientId = (int)($_POST['client_id'] ?? 0);
            $name = trim($_POST['competitor_name'] ?? '');
            $website = trim($_POST['competitor_website'] ?? '');
            if (!$clientId || $name === '') {
                throw new Exception('Client and competitor name are required.');
            }

            $stmt = $db->prepare("INSERT INTO competitors (client_id, name, slug, website) VALUES (?, ?, ?, ?)");
            $stmt->execute([$clientId, $name, slugify($name), $website]);
            setFlash('success', 'Competitor added.');
        }
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        setFlash('error', $e->getMessage());
    }

    header('Location: ' . BASE_URL . '/admin/clients.php');
    exit;
}

$clients = $db->query("
    SELECT cl.*, u.username, u.email, u.is_active,
           (SELECT COUNT(*) FROM uploads up WHERE up.client_id = cl.id) AS upload_count
    FROM clients cl
    JOIN users u ON u.id = cl.user_id
    ORDER BY cl.name
")->fetchAll();

$competitors = $db->query("
    SELECT co.*, cl.name AS client_name
    FROM competitors co
    JOIN clients cl ON cl.id = co.client_id
    ORDER BY cl.name, co.name
")->fetchAll();

renderHeader('Clients', 'clients');
?>

<div class="page-header">
  <div class="page-title">Clients & Competitors</div>
  <div class="page-subtitle">Create client logins and link competitor sites to each client.</div>
</div>

<div class="grid-2 gap-3 mb-3">
  <div class="card">
    <div class="card-title">Add Client</div>
    <form method="POST">
      <input type="hidden" name="action" value="add_client">
      <div class="form-group"><label class="form-label">Client Name</label><input class="form-control" name="name" required></div>
      <div class="form-group"><label class="form-label">Username</label><input class="form-control" name="username" required></div>
      <div class="form-group"><label class="form-label">Password</label><input class="form-control" name="password" type="password" required></div>
      <div class="form-group"><label class="form-label">Email</label><input class="form-control" name="email" type="email"></div>
      <div class="form-group"><label class="form-label">Website</label><input class="form-control" name="website" placeholder="https://"></div>
      <button class="btn btn-primary" type="submit">Create Client</button>
    </form>
  </div>

  <div class="card">
    <div class="card-title">Add Competitor</div>
    <form method="POST">
      <input type="hidden" name="action" value="add_competitor">
      <div class="form-group">
        <label class="form-label">Client</label>
        <select class="form-control" name="client_id" required>
          <option value="">Choose client</option>
          <?php foreach ($clients as $c): ?>
          <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group"><label class="form-label">Competitor Name</label><input class="form-control" name="competitor_name" required></div>
      <div class="form-group"><label class="form-label">Website</label><input class="form-control" name="competitor_website" placeholder="https://"></div>
      <button class="btn btn-primary" type="submit">Add Competitor</button>
    </form>
  </div>
</div>

<div class="grid-2 gap-3">
  <div class="card" style="padding:0;overflow:hidden;">
    <table>
      <thead><tr><th>Client</th><th>Username</th><th>Uploads</th><th>Website</th></tr></thead>
      <tbody>
      <?php foreach ($clients as $c): ?>
        <tr>
          <td style="font-weight:600;"><?= e($c['name']) ?></td>
          <td class="mono"><?= e($c['username']) ?></td>
          <td class="mono"><?= (int)$c['upload_count'] ?></td>
          <td class="text-muted"><?= e($c['website']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <div class="card" style="padding:0;overflow:hidden;">
    <table>
      <thead><tr><th>Client</th><th>Competitor</th><th>Website</th></tr></thead>
      <tbody>
      <?php foreach ($competitors as $c): ?>
        <tr>
          <td><?= e($c['client_name']) ?></td>
          <td style="font-weight:600;"><?= e($c['name']) ?></td>
          <td class="text-muted"><?= e($c['website']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php renderFooter(); ?>
