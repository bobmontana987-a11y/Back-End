<?php
session_start();
require_once __DIR__ . '/../config/db.php';

define('ADMIN_USER', 'admin');
define('ADMIN_PASS', 'admin');

$error = '';
$success = '';
$action = isset($_POST['action']) ? $_POST['action'] : '';

if ($action == 'login') {
    if (trim($_POST['username']) == ADMIN_USER && $_POST['password'] == ADMIN_PASS) {
        $_SESSION['admin'] = true;
        header('Location: backend.php');
        exit;
    } else {
        $error = 'Incorrect admin username or password.';
    }
}

if ($action == 'logout') {
    session_destroy();
    header('Location: backend.php');
    exit;
}

if (!isset($_SESSION['admin']) && $action != 'login' && $action != '') {
    $error = 'Not authorized.';
    $action = '';
}

if ($action == 'add_member') {
    $name = trim($_POST['name']);
    $user = trim($_POST['username']);
    $pass = $_POST['password'];
    $type = $_POST['type'];
    if ($name == '' || $user == '' || $pass == '') {
        $error = 'Fill in all member fields.';
    } else {
        $db = getDB();
        $stmt = $db->prepare('SELECT MemberID FROM Members WHERE Username = ?');
        $stmt->execute([$user]);
        if ($stmt->fetch()) {
            $error = 'Username already taken.';
        } else {
            $hash = password_hash($pass, PASSWORD_DEFAULT);
            $stmt = $db->prepare('INSERT INTO Members (Name, MembershipType, Username, Password) VALUES (?, ?, ?, ?)');
            $stmt->execute([$name, $type, $user, $hash]);
            $success = 'Member "' . $name . '" added.';
        }
    }
}

if ($action == 'delete_member') {
    $mid = $_POST['member_id'];
    $db = getDB();
    $db->prepare('DELETE FROM Enrollments WHERE MemberID = ?')->execute([$mid]);
    $db->prepare('DELETE FROM Payments WHERE MemberID = ?')->execute([$mid]);
    $db->prepare('DELETE FROM Members WHERE MemberID = ?')->execute([$mid]);
    $success = 'Member removed.';
}

if ($action == 'upgrade_member') {
    $db = getDB();
    $stmt = $db->prepare("UPDATE Members SET MembershipType = 'Premium' WHERE MemberID = ?");
    $stmt->execute([$_POST['member_id']]);
    $success = 'Member upgraded to Premium.';
}

if ($action == 'add_class') {
    $name = trim($_POST['classname']);
    $sched = trim($_POST['schedule']);
    if ($name == '' || $sched == '') {
        $error = 'Fill in class name and schedule.';
    } else {
        $db = getDB();
        $stmt = $db->prepare('INSERT INTO Classes (GymID, ClassName, Schedule) VALUES (1, ?, ?)');
        $stmt->execute([$name, $sched]);
        $success = 'Class "' . $name . '" added.';
    }
}

if ($action == 'delete_class') {
    $cid = $_POST['class_id'];
    $db = getDB();
    $db->prepare('DELETE FROM Enrollments WHERE ClassID = ?')->execute([$cid]);
    $db->prepare('DELETE FROM Classes WHERE ClassID = ?')->execute([$cid]);
    $success = 'Class removed.';
}

if ($action == 'add_enrollment') {
    $mid = $_POST['member_id'];
    $cid = $_POST['class_id'];
    $db = getDB();
    $stmt = $db->prepare('SELECT MembershipType FROM Members WHERE MemberID = ?');
    $stmt->execute([$mid]);
    $m = $stmt->fetch();
    if (!$m || $m['MembershipType'] != 'Premium') {
        $error = 'Only Premium members can be enrolled in classes.';
    } else {
        $stmt = $db->prepare('INSERT IGNORE INTO Enrollments (MemberID, ClassID) VALUES (?, ?)');
        $stmt->execute([$mid, $cid]);
        $success = 'Enrollment added.';
    }
}

if ($action == 'delete_enrollment') {
    $db = getDB();
    $stmt = $db->prepare('DELETE FROM Enrollments WHERE EnrollmentID = ?');
    $stmt->execute([$_POST['enrollment_id']]);
    $success = 'Enrollment removed.';
}

if ($action == 'add_payment') {
    $mid = $_POST['member_id'];
    $amount = $_POST['amount'];
    $date = $_POST['date'];
    if ($mid == '' || $amount <= 0) {
        $error = 'Select a member and enter a valid amount.';
    } else {
        $db = getDB();
        $stmt = $db->prepare('INSERT INTO Payments (MemberID, Amount, PaymentDate) VALUES (?, ?, ?)');
        $stmt->execute([$mid, $amount, $date]);
        $success = 'Payment recorded.';
    }
}

if ($action == 'delete_payment') {
    $db = getDB();
    $stmt = $db->prepare('DELETE FROM Payments WHERE PaymentID = ?');
    $stmt->execute([$_POST['payment_id']]);
    $success = 'Payment removed.';
}

if ($action == 'update_gym') {
    $loc = trim($_POST['location']);
    if ($loc == '') {
        $error = 'Enter a location.';
    } else {
        $db = getDB();
        $stmt = $db->prepare('UPDATE Gym SET Location = ?, Employees = ? WHERE GymID = 1');
        $stmt->execute([$loc, trim($_POST['employees'])]);
        $success = 'Gym info updated.';
    }
}

$members = []; $classes = []; $enrollments = []; $payments = []; $gym = [];
$totalRevenue = 0; $premiumCount = 0;

if (isset($_SESSION['admin'])) {
    $db = getDB();
    $members     = $db->query('SELECT * FROM Members ORDER BY MemberID')->fetchAll();
    $classes     = $db->query('SELECT * FROM Classes ORDER BY ClassID')->fetchAll();
    $enrollments = $db->query('SELECT e.EnrollmentID, e.MemberID, e.ClassID, m.Name AS MemberName, m.MembershipType, c.ClassName, c.Schedule FROM Enrollments e JOIN Members m ON e.MemberID = m.MemberID JOIN Classes c ON e.ClassID = c.ClassID ORDER BY e.EnrollmentID')->fetchAll();
    $payments    = $db->query('SELECT p.*, m.Name AS MemberName, m.MembershipType FROM Payments p JOIN Members m ON p.MemberID = m.MemberID ORDER BY p.PaymentDate DESC')->fetchAll();
    $gym         = $db->query('SELECT * FROM Gym WHERE GymID = 1')->fetch();
    foreach ($payments as $p) $totalRevenue += $p['Amount'];
    foreach ($members as $m) { if ($m['MembershipType'] == 'Premium') $premiumCount++; }
}

$activeTab = isset($_GET['tab']) ? $_GET['tab'] : 'members';
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Shawarma Gym - Admin</title>
<style>
body { font-family: Arial, sans-serif; font-size: 14px; background: #d8d8d8; margin: 0; padding: 0; }
a { color: #0055aa; }
#header { background: #222; color: white; padding: 10px 16px; overflow: hidden; }
#header h1 { display: inline; font-size: 18px; margin: 0; }
#header .label { color: #ff6666; font-size: 12px; margin-left: 10px; border: 1px solid #ff4444; padding: 1px 6px; }
#header .signout { float: right; font-size: 13px; margin-top: 3px; }
#header .signout a { color: yellow; }
.container { width: 360px; margin: 60px auto; background: white; border: 1px solid #bbb; padding: 24px; }
.container h2 { margin-top: 0; border-bottom: 1px solid #ccc; padding-bottom: 8px; }
.container p { font-size: 12px; color: #888; margin-top: 12px; }
.content { width: 920px; margin: 16px auto; }
.stats { display: table; width: 100%; border-spacing: 8px; border-collapse: separate; margin-bottom: 8px; }
.stat { display: table-cell; background: white; border: 1px solid #bbb; padding: 10px 16px; text-align: center; }
.stat .num { font-size: 28px; font-weight: bold; color: #336699; }
.stat .lbl { font-size: 11px; color: #666; }
.tabs { margin: 0; padding: 0; list-style: none; border-bottom: 2px solid #555; }
.tabs li { display: inline; }
.tabs li a { display: inline-block; padding: 6px 14px; background: #ccc; color: #333; border: 1px solid #aaa; border-bottom: none; text-decoration: none; font-size: 13px; font-weight: bold; }
.tabs li a:hover { background: #bbb; }
.tabs li a.active { background: white; color: black; border-bottom: 2px solid white; }
.tab-panel { display: none; }
.tab-panel.active { display: block; }
.section { background: white; border: 1px solid #bbb; margin-bottom: 14px; padding: 12px; }
.section h3 { margin-top: 0; border-bottom: 1px solid #ddd; padding-bottom: 6px; }
.add-form { display: flex; flex-wrap: wrap; gap: 6px; align-items: flex-end; margin-bottom: 12px; }
.add-form label { display: block; font-size: 11px; font-weight: bold; color: #555; margin-bottom: 2px; }
.add-form input, .add-form select { padding: 4px 6px; border: 1px solid #bbb; font-size: 13px; }
label { display: block; margin-bottom: 3px; font-size: 13px; font-weight: bold; }
input[type=text], input[type=password], input[type=number], input[type=date], select { padding: 5px; border: 1px solid #bbb; font-size: 13px; }
input[type=submit], button { background: #336699; color: white; border: 1px solid #225588; padding: 5px 14px; font-size: 13px; cursor: pointer; }
input[type=submit]:hover, button:hover { background: #225588; }
.btn-red { background: #993333; border-color: #772222; }
.btn-red:hover { background: #772222; }
.btn-green { background: #336633; border-color: #225522; }
.btn-green:hover { background: #225522; }
.error { background: #ffeeee; border: 1px solid #cc0000; color: #cc0000; padding: 6px 10px; margin-bottom: 10px; font-size: 13px; }
.success { background: #eeffee; border: 1px solid #006600; color: #006600; padding: 6px 10px; margin-bottom: 10px; font-size: 13px; }
table { width: 100%; border-collapse: collapse; font-size: 13px; }
th { background: #555; color: white; padding: 5px 8px; text-align: left; }
td { padding: 5px 8px; border-bottom: 1px solid #ddd; vertical-align: middle; }
tr:nth-child(even) td { background: #f5f5f5; }
.prem { background: #fff3cd; color: #664400; border: 1px solid #cc9900; padding: 1px 6px; font-size: 11px; font-weight: bold; }
.basic { background: #cce8ff; color: #003366; border: 1px solid #6699cc; padding: 1px 6px; font-size: 11px; font-weight: bold; }
.note { background: #fffbe6; border: 1px solid #e6cc00; padding: 6px 10px; font-size: 12px; margin-bottom: 10px; }
</style>
</head>
<body>

<div id="header">
    <h1>Shawarma Gym - Admin</h1><span class="label">ADMIN PANEL</span>
    <?php if (isset($_SESSION['admin'])) { ?>
    <div class="signout">
        Logged in as <strong>Admin</strong> &nbsp;|&nbsp;
        <form method="post" style="display:inline; margin:0;">
            <input type="hidden" name="action" value="logout">
            <a href="#" onclick="this.closest('form').submit(); return false;">Sign Out</a>
        </form>
    </div>
    <?php } ?>
</div>

<?php if (!isset($_SESSION['admin'])) { ?>
<div class="container">
    <h2>Admin Sign In</h2>
    <?php if ($error != '') echo '<div class="error">' . htmlspecialchars($error) . '</div>'; ?>
    <form method="post">
        <input type="hidden" name="action" value="login">
        <label>Username</label><input type="text" name="username" style="width:100%;margin-bottom:10px;" required>
        <label>Password</label><input type="password" name="password" style="width:100%;margin-bottom:10px;" required>
        <input type="submit" value="Sign In">
    </form>
    <p>Default login: admin / admin<br>Members use the <a href="../frontend.php">Member Portal</a>.</p>
</div>

<?php } else { ?>
<div class="content">

    <?php if ($error != '') echo '<div class="error">' . htmlspecialchars($error) . '</div>'; ?>
    <?php if ($success != '') echo '<div class="success">' . htmlspecialchars($success) . '</div>'; ?>

    <div class="stats">
        <div class="stat"><div class="num"><?= count($members) ?></div><div class="lbl">Total Members</div></div>
        <div class="stat"><div class="num"><?= $premiumCount ?></div><div class="lbl">Premium Members</div></div>
        <div class="stat"><div class="num"><?= count($classes) ?></div><div class="lbl">Classes</div></div>
        <div class="stat"><div class="num">$<?= number_format($totalRevenue, 2) ?></div><div class="lbl">Total Revenue</div></div>
    </div>

    <ul class="tabs">
        <li><a href="?tab=members"     class="<?= $activeTab == 'members'     ? 'active' : '' ?>">Members</a></li>
        <li><a href="?tab=classes"     class="<?= $activeTab == 'classes'     ? 'active' : '' ?>">Classes</a></li>
        <li><a href="?tab=enrollments" class="<?= $activeTab == 'enrollments' ? 'active' : '' ?>">Enrollments</a></li>
        <li><a href="?tab=payments"    class="<?= $activeTab == 'payments'    ? 'active' : '' ?>">Payments</a></li>
        <li><a href="?tab=gym"         class="<?= $activeTab == 'gym'         ? 'active' : '' ?>">Gym Info</a></li>
    </ul>

    <div class="tab-panel <?= $activeTab == 'members' ? 'active' : '' ?>">
        <div class="section"><h3>Add New Member</h3>
            <form method="post"><input type="hidden" name="action" value="add_member">
                <div class="add-form">
                    <div><label>Full Name</label><input type="text" name="name" placeholder="Full name"></div>
                    <div><label>Username</label><input type="text" name="username" placeholder="Username"></div>
                    <div><label>Password</label><input type="password" name="password" placeholder="Password"></div>
                    <div><label>Type</label><select name="type"><option value="Basic">Basic</option><option value="Premium">Premium</option></select></div>
                    <div><label>&nbsp;</label><input type="submit" value="Add Member"></div>
                </div>
            </form>
        </div>
        <div class="section"><h3>All Members</h3>
            <table>
                <tr><th>ID</th><th>Name</th><th>Username</th><th>Membership</th><th>Gym Access</th><th>Class Access</th><th>Actions</th></tr>
                <?php foreach ($members as $m) { ?>
                <tr>
                    <td><?= $m['MemberID'] ?></td><td><?= htmlspecialchars($m['Name']) ?></td>
                    <td><?= htmlspecialchars($m['Username']) ?></td>
                    <td><span class="<?= $m['MembershipType'] == 'Premium' ? 'prem' : 'basic' ?>"><?= $m['MembershipType'] ?></span></td>
                    <td>Yes</td><td><?= $m['MembershipType'] == 'Premium' ? 'Yes' : 'No' ?></td>
                    <td>
                        <?php if ($m['MembershipType'] == 'Basic') { ?><form method="post" style="display:inline;"><input type="hidden" name="action" value="upgrade_member"><input type="hidden" name="member_id" value="<?= $m['MemberID'] ?>"><button class="btn-green">Upgrade</button></form><?php } ?>
                        <form method="post" style="display:inline;" onsubmit="return confirm('Remove this member?')"><input type="hidden" name="action" value="delete_member"><input type="hidden" name="member_id" value="<?= $m['MemberID'] ?>"><button class="btn-red">Remove</button></form>
                    </td>
                </tr>
                <?php } ?>
                <?php if (count($members) == 0) echo '<tr><td colspan="7" style="color:#999;">No members yet.</td></tr>'; ?>
            </table>
        </div>
    </div>

    <div class="tab-panel <?= $activeTab == 'classes' ? 'active' : '' ?>">
        <div class="section"><h3>Add New Class</h3>
            <form method="post"><input type="hidden" name="action" value="add_class">
                <div class="add-form">
                    <div><label>Class Name</label><input type="text" name="classname" placeholder="e.g. Yoga Basics"></div>
                    <div><label>Schedule</label><input type="text" name="schedule" placeholder="e.g. Mon/Wed 18:00"></div>
                    <div><label>&nbsp;</label><input type="submit" value="Add Class"></div>
                </div>
            </form>
        </div>
        <div class="section"><h3>All Classes</h3>
            <table>
                <tr><th>ID</th><th>Class Name</th><th>Schedule</th><th>Enrolled Members</th><th>Actions</th></tr>
                <?php foreach ($classes as $c) {
                    $names = '';
                    foreach ($enrollments as $e) { if ($e['ClassID'] == $c['ClassID']) $names .= ($names ? ', ' : '') . $e['MemberName']; }
                ?>
                <tr>
                    <td><?= $c['ClassID'] ?></td><td><?= htmlspecialchars($c['ClassName']) ?></td>
                    <td><?= htmlspecialchars($c['Schedule']) ?></td>
                    <td><?= $names != '' ? htmlspecialchars($names) : '<em style="color:#999;">None</em>' ?></td>
                    <td><form method="post" onsubmit="return confirm('Remove this class?')"><input type="hidden" name="action" value="delete_class"><input type="hidden" name="class_id" value="<?= $c['ClassID'] ?>"><button class="btn-red">Remove</button></form></td>
                </tr>
                <?php } ?>
                <?php if (count($classes) == 0) echo '<tr><td colspan="5" style="color:#999;">No classes yet.</td></tr>'; ?>
            </table>
        </div>
    </div>

    <div class="tab-panel <?= $activeTab == 'enrollments' ? 'active' : '' ?>">
        <div class="section"><h3>Enroll a Member in a Class</h3>
            <div class="note">Only Premium members can be enrolled in classes.</div>
            <form method="post"><input type="hidden" name="action" value="add_enrollment">
                <div class="add-form">
                    <div><label>Premium Member</label>
                        <select name="member_id"><?php foreach ($members as $m) { if ($m['MembershipType'] != 'Premium') continue; ?><option value="<?= $m['MemberID'] ?>"><?= htmlspecialchars($m['Name']) ?></option><?php } ?></select>
                    </div>
                    <div><label>Class</label>
                        <select name="class_id"><?php foreach ($classes as $c) { ?><option value="<?= $c['ClassID'] ?>"><?= htmlspecialchars($c['ClassName']) ?></option><?php } ?></select>
                    </div>
                    <div><label>&nbsp;</label><input type="submit" value="Enroll"></div>
                </div>
            </form>
        </div>
        <div class="section"><h3>All Enrollments</h3>
            <table>
                <tr><th>ID</th><th>Member</th><th>Type</th><th>Class</th><th>Schedule</th><th>Actions</th></tr>
                <?php foreach ($enrollments as $e) { ?>
                <tr>
                    <td><?= $e['EnrollmentID'] ?></td><td><?= htmlspecialchars($e['MemberName']) ?></td>
                    <td><span class="<?= $e['MembershipType'] == 'Premium' ? 'prem' : 'basic' ?>"><?= $e['MembershipType'] ?></span></td>
                    <td><?= htmlspecialchars($e['ClassName']) ?></td><td><?= htmlspecialchars($e['Schedule']) ?></td>
                    <td><form method="post" onsubmit="return confirm('Remove this enrollment?')"><input type="hidden" name="action" value="delete_enrollment"><input type="hidden" name="enrollment_id" value="<?= $e['EnrollmentID'] ?>"><button class="btn-red">Remove</button></form></td>
                </tr>
                <?php } ?>
                <?php if (count($enrollments) == 0) echo '<tr><td colspan="6" style="color:#999;">No enrollments yet.</td></tr>'; ?>
            </table>
        </div>
    </div>

    <div class="tab-panel <?= $activeTab == 'payments' ? 'active' : '' ?>">
        <div class="section"><h3>Record a Payment</h3>
            <form method="post"><input type="hidden" name="action" value="add_payment">
                <div class="add-form">
                    <div><label>Member</label>
                        <select name="member_id"><?php foreach ($members as $m) { ?><option value="<?= $m['MemberID'] ?>"><?= htmlspecialchars($m['Name']) ?> (<?= $m['MembershipType'] ?>)</option><?php } ?></select>
                    </div>
                    <div><label>Amount ($)</label><input type="number" name="amount" step="0.01" min="0.01" style="width:90px;" placeholder="75.00"></div>
                    <div><label>Date</label><input type="date" name="date" value="<?= date('Y-m-d') ?>"></div>
                    <div><label>&nbsp;</label><input type="submit" value="Record Payment"></div>
                </div>
            </form>
        </div>
        <div class="section"><h3>All Payments</h3>
            <table>
                <tr><th>ID</th><th>Member</th><th>Type</th><th>Amount</th><th>Date</th><th>Actions</th></tr>
                <?php foreach ($payments as $p) { ?>
                <tr>
                    <td><?= $p['PaymentID'] ?></td><td><?= htmlspecialchars($p['MemberName']) ?></td>
                    <td><span class="<?= $p['MembershipType'] == 'Premium' ? 'prem' : 'basic' ?>"><?= $p['MembershipType'] ?></span></td>
                    <td style="color:green;font-weight:bold;">$<?= number_format($p['Amount'], 2) ?></td>
                    <td><?= htmlspecialchars($p['PaymentDate']) ?></td>
                    <td><form method="post" onsubmit="return confirm('Remove this payment?')"><input type="hidden" name="action" value="delete_payment"><input type="hidden" name="payment_id" value="<?= $p['PaymentID'] ?>"><button class="btn-red">Remove</button></form></td>
                </tr>
                <?php } ?>
                <?php if (count($payments) == 0) echo '<tr><td colspan="6" style="color:#999;">No payments yet.</td></tr>'; ?>
            </table>
        </div>
    </div>

    <div class="tab-panel <?= $activeTab == 'gym' ? 'active' : '' ?>">
        <div class="section"><h3>Gym Details</h3>
            <form method="post" style="max-width:420px;">
                <input type="hidden" name="action" value="update_gym">
                <label>Location</label>
                <input type="text" name="location" value="<?= htmlspecialchars($gym['Location']) ?>" style="width:100%;margin-bottom:10px;">
                <label>Employees (comma separated)</label>
                <input type="text" name="employees" value="<?= htmlspecialchars($gym['Employees']) ?>" style="width:100%;margin-bottom:10px;" placeholder="e.g. John Doe, Jane Smith">
                <input type="submit" value="Update Gym Info">
            </form>
        </div>
        <div class="section"><h3>Classes Hosted at This Gym</h3>
            <table>
                <tr><th>ID</th><th>Class Name</th><th>Schedule</th><th>Enrolled Count</th></tr>
                <?php foreach ($classes as $c) {
                    $cnt = 0;
                    foreach ($enrollments as $e) { if ($e['ClassID'] == $c['ClassID']) $cnt++; }
                ?>
                <tr><td><?= $c['ClassID'] ?></td><td><?= htmlspecialchars($c['ClassName']) ?></td><td><?= htmlspecialchars($c['Schedule']) ?></td><td><?= $cnt ?></td></tr>
                <?php } ?>
            </table>
        </div>
    </div>

</div>
<?php } ?>

</body>
</html>
