<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/route_guard.php';
require_once __DIR__ . '/../includes/staff_layout.php';
$staff = require_role('admin');
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'create') {
            $name = trim((string) ($_POST['route_name'] ?? ''));
            $corridor = filter_var($_POST['corridor_meters'] ?? null, FILTER_VALIDATE_INT);
            $waypointsText = trim((string) ($_POST['waypoints_json'] ?? ''));
            $points = decode_route_waypoints($waypointsText);
            if (mb_strlen($name) < 3 || mb_strlen($name) > 180 || !$corridor || $corridor < 25 || $corridor > 1000 || !$points) {
                throw new DomainException('Enter a route name, corridor between 25 and 1000 metres, and at least two valid [latitude, longitude] waypoints.');
            }
            $insert = $pdo->prepare("INSERT INTO routes (route_name, waypoints_json, corridor_meters, created_by) VALUES (?, ?, ?, ?)");
            $insert->execute([$name, json_encode($points, JSON_THROW_ON_ERROR), $corridor, $staff['id']]);
            flash('success', 'Route added. Partners can now select it and verify their location.');
            redirect('/staff/routes.php');
        }

        $routeId = filter_var($_POST['route_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$routeId) {
            throw new DomainException('Choose a valid route.');
        }
        if ($action === 'status') {
            $status = (string) ($_POST['status'] ?? '');
            if (!in_array($status, ['active', 'inactive'], true)) {
                throw new DomainException('Choose a valid route status.');
            }
            $pdo->prepare('UPDATE routes SET status = ? WHERE id = ?')->execute([$status, $routeId]);
            flash('success', 'Route status updated.');
        } elseif ($action === 'delete') {
            $pdo->prepare('DELETE FROM routes WHERE id = ?')->execute([$routeId]);
            flash('success', 'Route removed. Its partner selections and campaign targets were cleared.');
        } else {
            throw new DomainException('Unsupported route action.');
        }
        redirect('/staff/routes.php');
    } catch (DomainException $exception) {
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        $error = $exception->getCode() === '23000' ? 'A route with that name already exists.' : 'The route could not be saved.';
        if ($exception->getCode() !== '23000') {
            error_log('Route administration failed: ' . $exception->getMessage());
        }
    } catch (JsonException $exception) {
        $error = 'Route waypoints must be valid JSON.';
    }
}

$routes = $pdo->query("
    SELECT r.id, r.route_name, r.corridor_meters, r.status, r.created_at,
        (SELECT COUNT(*) FROM partner_routes pr WHERE pr.route_id = r.id) AS partner_count,
        (SELECT COUNT(*) FROM ad_route_targets art WHERE art.route_id = r.id) AS campaign_count
    FROM routes r ORDER BY r.route_name
")->fetchAll();
?>
<?php render_staff_header('Route management', $staff, 'routes'); ?>
<?php if ($notice = pull_flash()): ?><div class="flash <?= e($notice['type']) ?>" role="status"><?= e($notice['message']) ?></div><?php endif; ?>
<?php if ($error): ?><div class="flash error" role="alert"><?= e($error) ?></div><?php endif; ?>
<section class="staff-stats">
    <article class="staff-stat"><span class="staff-stat-icon">⌖</span><div><strong><?= count($routes) ?></strong><small>Managed routes</small></div></article>
    <article class="staff-stat"><span class="staff-stat-icon mint">◎</span><div><strong><?= count(array_filter($routes, static fn(array $route): bool => $route['status'] === 'active')) ?></strong><small>Active routes</small></div></article>
    <a class="staff-stat staff-stat-action" href="<?= e(app_url('staff/music.php')) ?>"><span class="staff-stat-icon purple">♫</span><div><strong>Music review</strong><small>Manage partner submissions</small></div></a>
</section>
<section class="panel staff-panel staff-create-panel"><div class="staff-section-heading"><div><div class="eyebrow">ROUTE CONFIGURATION</div><h2>Add an approved route</h2></div><span class="staff-section-mark">01</span></div>
    <form method="post" class="form-grid"><?= csrf_field() ?><input type="hidden" name="action" value="create">
        <label>Route name<input name="route_name" maxlength="180" required placeholder="Electronic City → BTM"></label>
        <label>Corridor radius in metres<input type="number" name="corridor_meters" min="25" max="1000" value="150" required><span class="field-hint">A GPS fix is accepted within this distance plus its reported accuracy.</span></label>
        <label class="span-two">Ordered waypoints as JSON <span class="field-hint">Array of [latitude, longitude] pairs, following the approved road path. At least 2 points; max 1000.</span><textarea name="waypoints_json" rows="5" required placeholder="[[12.845,77.660],[12.835,77.650],[12.920,77.610]]"></textarea></label>
        <div class="span-two staff-form-actions"><button class="button button-primary" type="submit">Add route <span>→</span></button></div>
    </form>
</section>
<section class="panel staff-panel"><div class="staff-section-heading"><div><div class="eyebrow">ROUTE DIRECTORY</div><h2>Approved routes</h2></div><span class="count-pill"><?= count($routes) ?> routes</span></div>
    <div class="table-scroll"><table class="data-table"><thead><tr><th>Route</th><th>Status</th><th>GPS corridor</th><th>Partners</th><th>Campaign targets</th><th>Actions</th></tr></thead><tbody>
    <?php if (!$routes): ?><tr><td class="table-empty" colspan="6">No routes have been added. Create one above to enable partner route selection.</td></tr><?php endif; ?>
    <?php foreach ($routes as $route): ?><tr>
        <td><strong><?= e($route['route_name']) ?></strong></td><td><span class="status-badge <?= $route['status'] === 'active' ? 'completed' : 'rejected' ?>"><?= e(ucfirst($route['status'])) ?></span></td>
        <td><?= (int) $route['corridor_meters'] ?> m</td><td><?= (int) $route['partner_count'] ?></td><td><?= (int) $route['campaign_count'] ?></td>
        <td><form method="post" style="display:inline-flex;gap:6px;align-items:center"><?= csrf_field() ?><input type="hidden" name="route_id" value="<?= (int) $route['id'] ?>"><input type="hidden" name="action" value="status"><input type="hidden" name="status" value="<?= $route['status'] === 'active' ? 'inactive' : 'active' ?>"><button class="button button-outline" type="submit"><?= $route['status'] === 'active' ? 'Deactivate' : 'Activate' ?></button></form>
        <form method="post" style="display:inline-flex" onsubmit="return confirm('Remove this route and its selections/targets?')"><?= csrf_field() ?><input type="hidden" name="route_id" value="<?= (int) $route['id'] ?>"><input type="hidden" name="action" value="delete"><button class="button button-outline" type="submit">Remove</button></form></td>
    </tr><?php endforeach; ?>
    </tbody></table></div>
</section>
<?php render_staff_footer(); ?>
