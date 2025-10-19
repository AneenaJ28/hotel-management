<?php
// app.php
// Single entrypoint for Hotel Management site (guest pages + admin pages)
// Place with index.html and styles.css in your XAMPP htdocs/hotel folder

session_start();

/**
 * CONFIG - adjust if needed
 */
$DB_HOST = 'localhost';
$DB_USER = 'root';
$DB_PASS = '';     // default XAMPP, set if you changed it
$DB_NAME = 'hotel_mgmt';

/**
 * Connect
 */
$mysqli = new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);
if ($mysqli->connect_errno) {
    die("Database connection failed: " . $mysqli->connect_error);
}
$mysqli->set_charset('utf8mb4');

/**
 * Helpers
 */
function e($s) {
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function flash_set($k, $v) {
    $_SESSION['flash'][$k] = $v;
}
function flash_get($k) {
    if (!empty($_SESSION['flash'][$k])) {
        $v = $_SESSION['flash'][$k];
        unset($_SESSION['flash'][$k]);
        return $v;
    }
    return null;
}

/**
 * Simple CSRF token for admin-protected forms
 */
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
}
function csrf_token() {
    return $_SESSION['csrf_token'];
}
function csrf_check($token) {
    return !empty($token) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Authentication helpers
 */
function is_admin_logged_in() {
    return !empty($_SESSION['admin_id']);
}
function require_admin() {
    if (!is_admin_logged_in()) {
        header('Location: app.php?action=admin_login');
        exit;
    }
}

/**
 * Routing
 */
$action = isset($_GET['action']) ? $_GET['action'] : 'home';

/**
 * ADMIN LOGIN
 */
if ($action === 'admin_login') {
    // If already logged in, redirect to dashboard
    if (is_admin_logged_in()) {
        header('Location: app.php?action=admin_dashboard');
        exit;
    }

    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $email = isset($_POST['email']) ? trim($_POST['email']) : '';
        $password = isset($_POST['password']) ? $_POST['password'] : '';

        if (!$email || !$password) {
            $error = 'Please provide both email and password.';
        } else {
            $stmt = $mysqli->prepare("SELECT id, password_hash FROM admins WHERE email = ? LIMIT 1");
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows === 1) {
                $stmt->bind_result($id, $ph);
                $stmt->fetch();
                if ($password === $ph) {
                // OK
                    $_SESSION['admin_id'] = $id;
                    flash_set('notice', 'Logged in successfully.');
                    header('Location: app.php?action=admin_dashboard');
                    exit;
                } else {
                    $error = 'Invalid credentials.';
                }
            } else {
                $error = 'Invalid credentials.';
            }
            $stmt->close();
        }
    }

    // Render login form
    ?>
    <!doctype html>
    <html>
    <head>
      <meta charset="utf-8"/>
      <meta name="viewport" content="width=device-width,initial-scale=1"/>
      <title>Admin Login - Quilon Hotel</title>
      <link rel="stylesheet" href="styles.css"/>
    </head>
    <body>
      <div class="container">
        <h2>Admin Login</h2>
        <?php if ($error): ?>
          <div class="error"><?php echo e($error); ?></div>
        <?php endif; ?>
        <form method="post" novalidate>
          <div class="form-row"><label>Email</label><input type="email" name="email" required></div>
          <div class="form-row"><label>Password</label><input type="password" name="password" required></div>
          <input type="submit" value="Login">
        </form>
        <p class="small"><a href="index.html">Back to home</a></p>
      </div>
    </body>
    </html>
    <?php
    exit;
}

/**
 * LOGOUT
 */
if ($action === 'logout') {
    session_unset();
    session_destroy();
    header('Location: index.html');
    exit;
}

/**
 * ADMIN DASHBOARD
 */
if ($action === 'admin_dashboard') {
    require_admin();

    $notice = flash_get('notice');
    $error = '';

    // Handle POST actions (all admin actions require valid CSRF token)
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
        if (!csrf_check($token)) {
            $error = 'Invalid CSRF token. Please refresh the page and try again.';
        } else {
            // Add guest
            if (isset($_POST['add_guest'])) {
                $name = trim($_POST['name'] ?? '');
                $email = trim($_POST['email'] ?? '');
                if (!$name || !$email) {
                    $error = 'Guest name and email are required.';
                } else {
                    $stmt = $mysqli->prepare("INSERT INTO guests (name, email) VALUES (?, ?)");
                    $stmt->bind_param('ss', $name, $email);
                    $stmt->execute();
                    $stmt->close();
                    $notice = 'Guest added.';
                }
            }

            // Remove guest
            if (isset($_POST['remove_guest'])) {
                $gid = (int)($_POST['guest_id'] ?? 0);
                if ($gid > 0) {
                    $stmt = $mysqli->prepare("DELETE FROM guests WHERE id = ?");
                    $stmt->bind_param('i', $gid);
                    $stmt->execute();
                    $stmt->close();
                    $notice = 'Guest removed.';
                }
            }

            // Add worker
            if (isset($_POST['add_worker'])) {
                $wname = trim($_POST['wname'] ?? '');
                $wtitle = trim($_POST['wtitle'] ?? '');
                if (!$wname || !$wtitle) {
                    $error = 'Worker name and title are required.';
                } else {
                    $stmt = $mysqli->prepare("INSERT INTO workers (name, title) VALUES (?, ?)");
                    $stmt->bind_param('ss', $wname, $wtitle);
                    $stmt->execute();
                    $stmt->close();
                    $notice = 'Worker added.';
                }
            }

            // Update worker title
            if (isset($_POST['update_worker'])) {
                $wid = (int)($_POST['worker_id'] ?? 0);
                $wtitle = trim($_POST['wtitle'] ?? '');
                if ($wid <= 0 || !$wtitle) {
                    $error = 'Worker ID and new title are required.';
                } else {
                    $stmt = $mysqli->prepare("UPDATE workers SET title = ? WHERE id = ?");
                    $stmt->bind_param('si', $wtitle, $wid);
                    $stmt->execute();
                    $stmt->close();
                    $notice = 'Worker updated.';
                }
            }

            // Remove worker
            if (isset($_POST['remove_worker'])) {
                $wid = (int)($_POST['worker_id'] ?? 0);
                if ($wid > 0) {
                    $stmt = $mysqli->prepare("DELETE FROM workers WHERE id = ?");
                    $stmt->bind_param('i', $wid);
                    $stmt->execute();
                    $stmt->close();
                    $notice = 'Worker removed.';
                }
            }
        }
    }

    // Fetch lists for display
    $guests = $mysqli->query("SELECT id, name, email, created_at FROM guests ORDER BY id DESC");
    $workers = $mysqli->query("SELECT id, name, title, created_at FROM workers ORDER BY id DESC");

    ?>
    <!doctype html>
    <html>
    <head>
      <meta charset="utf-8"/>
      <meta name="viewport" content="width=device-width,initial-scale=1"/>
      <title>Admin Dashboard - Quilon Hotel</title>
      <link rel="stylesheet" href="styles.css"/>
    </head>
    <body>
      <div class="container">
        <h2>Admin Dashboard</h2>

        <?php if ($notice): ?><div class="notice"><?php echo e($notice); ?></div><?php endif; ?>
        <?php if ($error): ?><div class="error"><?php echo e($error); ?></div><?php endif; ?>

        <section>
          <h3>Guests</h3>
          <form method="post" style="margin-bottom:12px">
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
            <div class="form-row"><label>Name</label><input name="name" required></div>
            <div class="form-row"><label>Email</label><input name="email" type="email" required></div>
            <input type="submit" name="add_guest" value="Add Guest">
          </form>

          <table>
            <thead><tr><th>ID</th><th>Name</th><th>Email</th><th>Added</th><th></th></tr></thead>
            <tbody>
              <?php while ($g = $guests->fetch_assoc()): ?>
                <tr>
                  <td><?php echo e($g['id']); ?></td>
                  <td><?php echo e($g['name']); ?></td>
                  <td><?php echo e($g['email']); ?></td>
                  <td class="small"><?php echo e($g['created_at']); ?></td>
                  <td class="actions">
                    <form method="post" style="display:inline">
                      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                      <input type="hidden" name="guest_id" value="<?php echo e($g['id']); ?>">
                      <button type="submit" name="remove_guest">Remove</button>
                    </form>
                  </td>
                </tr>
              <?php endwhile; ?>
            </tbody>
          </table>
        </section>

        <section style="margin-top:20px">
          <h3>Workers</h3>
          <form method="post" style="margin-bottom:12px">
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
            <div class="form-row"><label>Name</label><input name="wname" required></div>
            <div class="form-row"><label>Title</label><input name="wtitle" required></div>
            <input type="submit" name="add_worker" value="Add Worker">
          </form>

          <table>
            <thead><tr><th>ID</th><th>Name</th><th>Title</th><th>Added</th><th></th></tr></thead>
            <tbody>
              <?php while ($w = $workers->fetch_assoc()): ?>
                <tr>
                  <td><?php echo e($w['id']); ?></td>
                  <td><?php echo e($w['name']); ?></td>
                  <td><?php echo e($w['title']); ?></td>
                  <td class="small"><?php echo e($w['created_at']); ?></td>
                  <td class="actions">
                    <form method="post" style="display:inline">
                      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                      <input type="hidden" name="worker_id" value="<?php echo e($w['id']); ?>">
                      <input type="text" name="wtitle" placeholder="new title" required>
                      <button type="submit" name="update_worker">Update</button>
                    </form>
                    <form method="post" style="display:inline">
                      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                      <input type="hidden" name="worker_id" value="<?php echo e($w['id']); ?>">
                      <button type="submit" name="remove_worker">Remove</button>
                    </form>
                  </td>
                </tr>
              <?php endwhile; ?>
            </tbody>
          </table>
        </section>

        <p style="margin-top:18px">
          <a href="app.php?action=logout">Logout</a> | <a href="index.html">Home</a>
        </p>
      </div>
    </body>
    </html>
    <?php
    exit;
}

/**
 * ROOMS (Guest view and Bookings)
 */
if ($action === 'rooms') {
    $notice = '';
    $error = '';

    // If booking posted
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['book'])) {
        $gname = trim($_POST['gname'] ?? '');
        $gemail = trim($_POST['gemail'] ?? '');
        $room_id = (int)($_POST['room_id'] ?? 0);
        $checkin = $_POST['checkin'] ?? '';
        $checkout = $_POST['checkout'] ?? '';

        // Basic validation
        if (!$gname || !$gemail || !$room_id || !$checkin || !$checkout) {
            $error = 'Please fill all booking fields.';
        } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $checkin) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $checkout)) {
            $error = 'Invalid dates.';
        } elseif ($checkout <= $checkin) {
            $error = 'Checkout date must be after checkin date.';
        } else {
            // Insert guest (simple approach: always create new guest record)
            $stmt = $mysqli->prepare("INSERT INTO guests (name, email) VALUES (?, ?)");
            $stmt->bind_param('ss', $gname, $gemail);
            if ($stmt->execute()) {
                $guest_id = $stmt->insert_id;
                $stmt->close();

                // Insert booking
                $stmt = $mysqli->prepare("INSERT INTO bookings (guest_id, room_id, checkin, checkout, created_at) VALUES (?, ?, ?, ?, NOW())");
                $stmt->bind_param('iiss', $guest_id, $room_id, $checkin, $checkout);
                if ($stmt->execute()) {
                    $booking_id = $stmt->insert_id;
                    $notice = "Booking successful. Booking ID: " . $booking_id;
                } else {
                    $error = "Failed to create booking: " . $stmt->error;
                }
                $stmt->close();
            } else {
                $error = "Failed to create guest: " . $stmt->error;
                $stmt->close();
            }
        }
    }

    // Fetch rooms for listing and select
    $rooms_res = $mysqli->query("SELECT id, room_number, type, price FROM rooms ORDER BY id ASC");

    ?>
    <!doctype html>
    <html>
    <head>
      <meta charset="utf-8"/>
      <meta name="viewport" content="width=device-width,initial-scale=1"/>
      <title>Rooms - Quilon Hotel</title>
      <link rel="stylesheet" href="styles.css"/>
    </head>
    <body>
      <div class="container">
        <h2>Rooms</h2>
        <?php if ($notice): ?><div class="notice"><?php echo e($notice); ?></div><?php endif; ?>
        <?php if ($error): ?><div class="error"><?php echo e($error); ?></div><?php endif; ?>

        <table>
          <thead><tr><th>Room</th><th>Type</th><th>Price / night</th></tr></thead>
          <tbody>
            <?php
            // We rewind and fetch rows for the table
            $rooms_res->data_seek(0);
            while ($r = $rooms_res->fetch_assoc()):
            ?>
              <tr>
                <td><?php echo e($r['room_number']); ?></td>
                <td><?php echo e($r['type']); ?></td>
                <td><?php echo e($r['price']); ?></td>
              </tr>
            <?php endwhile; ?>
          </tbody>
        </table>

        <h3 style="margin-top:18px">Make a Booking</h3>
        <form method="post">
          <div class="form-row"><label>Your name</label><input name="gname" required></div>
          <div class="form-row"><label>Your email</label><input name="gemail" type="email" required></div>
          <div class="form-row"><label>Room</label>
            <select name="room_id" required>
              <?php
              $rooms_res->data_seek(0);
              while ($row = $rooms_res->fetch_assoc()) {
                  echo "<option value=\"" . e($row['id']) . "\">" . e($row['room_number']) . " — " . e($row['type']) . "</option>";
              }
              ?>
            </select>
          </div>
          <div class="form-row"><label>Check-in</label><input name="checkin" type="date" required></div>
          <div class="form-row"><label>Check-out</label><input name="checkout" type="date" required></div>
          <input type="submit" name="book" value="Book Now">
        </form>

        <p class="small"><a href="index.html">Back to home</a></p>
      </div>
    </body>
    </html>
    <?php
    exit;
}

/**
 * DEFAULT - redirect to home
 */
header('Location: index.html');
exit;
