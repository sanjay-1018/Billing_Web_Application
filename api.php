<?php
ob_start();
error_reporting(0);
ini_set('display_errors', '0');

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    ob_end_clean(); http_response_code(200); exit;
}

// ============================================================
// DATABASE — Edit for InfinityFree; defaults work for XAMPP
// ============================================================
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'ganesh_auto_consulting');

// ============================================================
// HELPERS
// ============================================================
function getDB() {
    $db = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    if ($db->connect_error) {
        sendJSON(['error' => 'DB connection failed: ' . $db->connect_error], 500);
    }
    $db->set_charset('utf8mb4');
    return $db;
}

// Simple query → all rows (no prepared stmt needed, values are safe integers/escaped strings)
function qAll($db, $sql) {
    $res = $db->query($sql);
    if (!$res) return [];
    $rows = [];
    while ($r = $res->fetch_assoc()) $rows[] = $r;
    $res->free();
    return $rows;
}

function qOne($db, $sql) {
    $rows = qAll($db, $sql);
    return $rows[0] ?? null;
}

// Prepared statement → all rows using bind_result (works without mysqlnd)
function pAll($db, $sql, $types, $params) {
    $stmt = $db->prepare($sql);
    if (!$stmt) return [];
    $stmt->bind_param($types, ...$params);
    $stmt->execute();

    $meta = $stmt->result_metadata();
    if (!$meta) { $stmt->close(); return []; }

    $cols = [];
    while ($f = $meta->fetch_field()) $cols[] = $f->name;
    $meta->free_result();

    $row  = array_fill_keys($cols, null);
    $refs = [];
    foreach ($cols as $c) $refs[] = &$row[$c];
    call_user_func_array([$stmt, 'bind_result'], $refs);

    $rows = [];
    while ($stmt->fetch()) {
        $copy = [];
        foreach ($cols as $c) $copy[$c] = $row[$c];
        $rows[] = $copy;
    }
    $stmt->close();
    return $rows;
}

function pOne($db, $sql, $types, $params) {
    $rows = pAll($db, $sql, $types, $params);
    return $rows[0] ?? null;
}

// Prepared execute with no result fetch (INSERT/UPDATE/DELETE)
function pExec($db, $sql, $types, $params) {
    $stmt = $db->prepare($sql);
    if (!$stmt) return false;
    $stmt->bind_param($types, ...$params);
    $ok = $stmt->execute();
    $insertId = $db->insert_id;
    $stmt->close();
    return $ok ? $insertId : false;
}

function sendJSON($data, $code = 200) {
    ob_end_clean();
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

function err($msg, $code = 400) { sendJSON(['error' => $msg], $code); }

function requireAuth() {
    if (empty($_SESSION['admin_logged_in'])) err('Unauthorized', 401);
}

function safeInt($v)   { return (int)$v; }
function safeFloat($v) { return (float)$v; }
function safeStr($v)   { $s = trim((string)($v ?? '')); return $s; }
function safeDate($v)  { $s = trim((string)($v ?? '')); return strlen($s) >= 8 ? $s : null; }

function param($key, $default = '') {
    global $body;
    if (isset($_GET[$key]))  return $_GET[$key];
    if (isset($body[$key]))  return $body[$key];
    return $default;
}

// ============================================================
// REQUEST
// ============================================================
$rawBody = @file_get_contents('php://input');
$body    = [];
if ($rawBody) {
    $decoded = json_decode($rawBody, true);
    if (is_array($decoded)) $body = $decoded;
}
$action = trim($_GET['action'] ?? $body['action'] ?? '');

// ============================================================
// ROUTER
// ============================================================
switch ($action) {
    case 'login':           doLogin();         break;
    case 'logout':          doLogout();        break;
    case 'check_session':   checkSession();    break;
    case 'get_dashboard':   getDashboard();    break;
    case 'get_weekly':      getWeekly();       break;
    case 'get_recent':      getRecent();       break;
    case 'get_spares':      getSpares();       break;
    case 'save_spare':      saveSpare();       break;
    case 'delete_spare':    deleteSpare();     break;
    case 'get_customers':   getCustomers();    break;
    case 'get_customer':    getCustomer();     break;
    case 'save_customer':   saveCustomer();    break;
    case 'delete_customer': deleteCustomer();  break;
    case 'get_bills':       getBills();        break;
    case 'get_bill':        getBill();         break;
    case 'next_bill_no':    nextBillNo();      break;
    case 'save_bill':       saveBill();        break;
    case 'delete_bill':     deleteBill();      break;
    case 'income_daily':    incomeDaily();     break;
    case 'income_monthly':  incomeMonthly();   break;
    case 'income_yearly':   incomeYearly();    break;
    default: err('Unknown action: ' . htmlspecialchars($action), 404);
}

// ============================================================
// AUTH
// ============================================================
function doLogin() {
    global $body;

    $username = safeStr($body['username'] ?? '');
    $password = safeStr($body['password'] ?? '');
    if ($username === '' || $password === '') err('Username and password required');

    $db = getDB();

    // Use simple query with escaped value — avoids bind_result issues on some hosts
    $u   = $db->real_escape_string($username);
    $row = qOne($db, "SELECT id, password_hash, full_name FROM admin_users WHERE username='$u' AND is_active=1 LIMIT 1");

    if (!$row) { $db->close(); err('Invalid credentials', 401); }

    $hash = (string)($row['password_hash'] ?? '');
    $ok   = ($hash === $password) || (strlen($hash) > 20 && password_verify($password, $hash));
    if (!$ok) { $db->close(); err('Invalid credentials', 401); }

    $uid = (int)$row['id'];
    $db->query("UPDATE admin_users SET last_login=NOW() WHERE id=$uid");
    $db->close();

    $_SESSION['admin_logged_in'] = true;
    $_SESSION['admin_id']        = $uid;
    $_SESSION['admin_name']      = (string)($row['full_name'] ?? 'Admin');

    sendJSON(['success' => true, 'name' => (string)($row['full_name'] ?? 'Admin')]);
}

function doLogout() {
    $_SESSION = [];
    @session_destroy();
    sendJSON(['success' => true]);
}

function checkSession() {
    sendJSON(['logged_in' => !empty($_SESSION['admin_logged_in'])]);
}

// ============================================================
// DASHBOARD
// ============================================================
function getDashboard() {
    requireAuth();
    $db    = getDB();
    $today = $db->real_escape_string(date('Y-m-d'));
    $m     = (int)date('m');
    $y     = (int)date('Y');

    $d1 = qOne($db, "SELECT COUNT(*) AS c, COALESCE(SUM(grand_total),0) AS t FROM service_bills WHERE bill_date='$today'");
    $d2 = qOne($db, "SELECT COUNT(*) AS c, COALESCE(SUM(grand_total),0) AS t FROM service_bills WHERE MONTH(bill_date)=$m AND YEAR(bill_date)=$y");
    $d3 = qOne($db, "SELECT COUNT(*) AS c FROM customers");
    $d4 = qOne($db, "SELECT COUNT(*) AS c FROM spare_parts WHERE is_active=1");
    $db->close();

    sendJSON([
        'today_income'   => (float)($d1['t'] ?? 0),
        'today_count'    => (int)($d1['c']   ?? 0),
        'month_income'   => (float)($d2['t'] ?? 0),
        'month_count'    => (int)($d2['c']   ?? 0),
        'customer_count' => (int)($d3['c']   ?? 0),
        'spare_count'    => (int)($d4['c']   ?? 0),
    ]);
}

function getWeekly() {
    requireAuth();
    $db   = getDB();
    $rows = [];
    for ($i = 6; $i >= 0; $i--) {
        $d   = date('Y-m-d', strtotime("-{$i} days"));
        $ds  = $db->real_escape_string($d);
        $row = qOne($db, "SELECT COALESCE(SUM(grand_total),0) AS t FROM service_bills WHERE bill_date='$ds'");
        $rows[] = ['date' => $d, 'total' => (float)($row['t'] ?? 0)];
    }
    $db->close();
    sendJSON($rows);
}

function getRecent() {
    requireAuth();
    $db   = getDB();
    $rows = qAll($db,
        "SELECT sb.bill_number, sb.bill_date, sb.vehicle_name, sb.grand_total,
         COALESCE(c.full_name,'Walk-in') AS cust_name
         FROM service_bills sb
         LEFT JOIN customers c ON c.id=sb.customer_id
         ORDER BY sb.bill_date DESC, sb.id DESC LIMIT 5");
    $db->close();
    sendJSON($rows);
}

// ============================================================
// SPARES
// ============================================================
function getSpares() {
    requireAuth();
    $db = getDB();
    $q  = '%' . $db->real_escape_string(safeStr(param('q'))) . '%';
    $rows = qAll($db,
        "SELECT id, part_name, part_number, category, quantity, unit_price, min_stock
         FROM spare_parts
         WHERE is_active=1 AND (part_name LIKE '$q' OR COALESCE(part_number,'') LIKE '$q')
         ORDER BY part_name");
    $db->close();
    sendJSON($rows);
}

function saveSpare() {
    requireAuth();
    global $body;
    $id    = safeInt($body['id']           ?? 0);
    $name  = safeStr($body['part_name']    ?? '');
    $pno   = safeStr($body['part_number']  ?? '');
    $cat   = safeStr($body['category']     ?? 'Others');
    $qty   = safeInt($body['quantity']     ?? 0);
    $price = safeFloat($body['unit_price'] ?? 0);
    $min   = safeInt($body['min_stock']    ?? 5);
    if ($name === '') err('Part name is required');

    $db = getDB();
    if ($id > 0) {
        $r = pExec($db,
            'UPDATE spare_parts SET part_name=?,part_number=?,category=?,quantity=?,unit_price=?,min_stock=? WHERE id=?',
            'sssidii', [$name,$pno,$cat,$qty,$price,$min,$id]);
    } else {
        $r = pExec($db,
            'INSERT INTO spare_parts (part_name,part_number,category,quantity,unit_price,min_stock) VALUES (?,?,?,?,?,?)',
            'sssidi', [$name,$pno,$cat,$qty,$price,$min]);
    }
    $newId = ($id > 0) ? $id : (int)$r;
    $db->close();
    if ($r === false) err('Save spare failed');
    sendJSON(['success' => true, 'id' => $newId]);
}

function deleteSpare() {
    requireAuth();
    global $body;
    $id = safeInt($body['id'] ?? $_GET['id'] ?? 0);
    if (!$id) err('ID required');
    $db = getDB();
    pExec($db, 'UPDATE spare_parts SET is_active=0 WHERE id=?', 'i', [$id]);
    $db->close();
    sendJSON(['success' => true]);
}

// ============================================================
// CUSTOMERS
// ============================================================
function getCustomers() {
    requireAuth();
    $db = getDB();
    $q  = '%' . $db->real_escape_string(safeStr(param('q'))) . '%';
    $rows = qAll($db,
        "SELECT id,full_name,phone,alt_phone,address,vehicle_name,reg_number,
                last_service_date,last_service_km,next_service_date,next_service_km
         FROM customers
         WHERE full_name LIKE '$q' OR phone LIKE '$q' OR reg_number LIKE '$q'
         ORDER BY full_name");
    $db->close();
    sendJSON($rows);
}

function getCustomer() {
    requireAuth();
    $id = safeInt(param('id'));
    if (!$id) err('ID required');
    $db  = getDB();
    $row = qOne($db, "SELECT * FROM customers WHERE id=$id LIMIT 1");
    if (!$row) { $db->close(); err('Not found', 404); }
    $bills = qAll($db, "SELECT bill_number, bill_date, grand_total FROM service_bills WHERE customer_id=$id ORDER BY bill_date DESC");
    $db->close();
    $row['bills'] = $bills;
    sendJSON($row);
}

function saveCustomer() {
    requireAuth();
    global $body;
    $id     = safeInt($body['id']               ?? 0);
    $name   = safeStr($body['full_name']         ?? '');
    $phone  = safeStr($body['phone']             ?? '');
    $phone2 = safeStr($body['alt_phone']         ?? '');
    $addr   = safeStr($body['address']           ?? '');
    $vname  = safeStr($body['vehicle_name']      ?? '');
    $regno  = safeStr($body['reg_number']        ?? '');
    $sdate  = safeDate($body['last_service_date'] ?? '');
    $skm    = safeInt($body['last_service_km']    ?? 0);
    $ndate  = safeDate($body['next_service_date'] ?? '');
    $nkm    = safeInt($body['next_service_km']    ?? 0);
    if ($name === '' || $phone === '') err('Name and phone are required');

    $db = getDB();
    if ($id > 0) {
        $r = pExec($db,
            'UPDATE customers SET full_name=?,phone=?,alt_phone=?,address=?,vehicle_name=?,reg_number=?,last_service_date=?,last_service_km=?,next_service_date=?,next_service_km=? WHERE id=?',
            'sssssssisii', [$name,$phone,$phone2,$addr,$vname,$regno,$sdate,$skm,$ndate,$nkm,$id]);
        $newId = $id;
    } else {
        $r = pExec($db,
            'INSERT INTO customers (full_name,phone,alt_phone,address,vehicle_name,reg_number,last_service_date,last_service_km,next_service_date,next_service_km) VALUES (?,?,?,?,?,?,?,?,?,?)',
            'sssssssisi', [$name,$phone,$phone2,$addr,$vname,$regno,$sdate,$skm,$ndate,$nkm]);
        $newId = (int)$r;
    }
    $db->close();
    if ($r === false) err('Save customer failed');
    sendJSON(['success' => true, 'id' => $newId]);
}

function deleteCustomer() {
    requireAuth();
    global $body;
    $id = safeInt($body['id'] ?? $_GET['id'] ?? 0);
    if (!$id) err('ID required');
    $db = getDB();
    pExec($db, 'DELETE FROM customers WHERE id=?', 'i', [$id]);
    $db->close();
    sendJSON(['success' => true]);
}

// ============================================================
// BILLS
// ============================================================
function nextBillNo() {
    requireAuth();
    $db  = getDB();
    $row = qOne($db, "SELECT COALESCE(MAX(CAST(SUBSTRING(bill_number,5) AS UNSIGNED)),0)+1 AS n FROM service_bills");
    $db->close();
    $num = (int)($row['n'] ?? 1);
    sendJSON(['bill_number' => 'GAC-' . str_pad($num, 3, '0', STR_PAD_LEFT)]);
}

function getBills() {
    requireAuth();
    $db   = getDB();
    $q    = '%' . $db->real_escape_string(safeStr(param('q'))) . '%';
    $rows = qAll($db,
        "SELECT sb.id, sb.bill_number, sb.bill_date, sb.vehicle_name, sb.reg_number,
                sb.labour_name, sb.labour_charge, sb.spares_total, sb.grand_total,
                sb.current_km, sb.next_service_date, sb.next_service_km,
                COALESCE(c.full_name,'Walk-in') AS cust_name
         FROM service_bills sb
         LEFT JOIN customers c ON c.id=sb.customer_id
         WHERE sb.bill_number LIKE '$q'
            OR COALESCE(c.full_name,'') LIKE '$q'
            OR sb.vehicle_name LIKE '$q'
            OR sb.reg_number LIKE '$q'
         ORDER BY sb.bill_date DESC, sb.id DESC");
    $db->close();
    sendJSON($rows);
}

function getBill() {
    requireAuth();
    $id  = safeInt(param('id'));
    if (!$id) err('ID required');
    $db   = getDB();
    $bill = qOne($db,
        "SELECT sb.*, COALESCE(c.full_name,'Walk-in') AS cust_name, COALESCE(c.phone,'') AS phone
         FROM service_bills sb
         LEFT JOIN customers c ON c.id=sb.customer_id
         WHERE sb.id=$id LIMIT 1");
    if (!$bill) { $db->close(); err('Bill not found', 404); }
    $spares = qAll($db, "SELECT id,spare_part_id,item_name,quantity,unit_price,line_total FROM bill_spare_items WHERE bill_id=$id ORDER BY id");
    $db->close();
    $bill['spares'] = $spares;
    sendJSON($bill);
}

function saveBill() {
    requireAuth();
    global $body;

    $custId       = safeInt($body['customer_id']       ?? 0);
    $date         = safeStr($body['bill_date']          ?? date('Y-m-d'));
    $labour       = safeStr($body['labour_name']        ?? '');
    $labourCharge = safeFloat($body['labour_charge']    ?? 0);
    $vname        = safeStr($body['vehicle_name']       ?? '');
    $regno        = safeStr($body['reg_number']         ?? '');
    $curkm        = safeInt($body['current_km']         ?? 0);
    $nextDate     = safeDate($body['next_service_date'] ?? '');
    $nextKm       = safeInt($body['next_service_km']    ?? 0);
    $spares       = is_array($body['spares'] ?? null) ? $body['spares'] : [];

    if (!$custId || $date === '' || $labour === '') err('Customer, date, and labour name are required');

    $db = getDB();

    // Bill number
    $bnRow  = qOne($db, "SELECT COALESCE(MAX(CAST(SUBSTRING(bill_number,5) AS UNSIGNED)),0)+1 AS n FROM service_bills");
    $billNo = 'GAC-' . str_pad((int)($bnRow['n'] ?? 1), 3, '0', STR_PAD_LEFT);

    // Totals
    $spTotal = 0;
    foreach ($spares as $sp) $spTotal += safeFloat($sp['quantity']??0) * safeFloat($sp['unit_price']??0);
    $spTotal    = round($spTotal, 2);
    $grandTotal = round($spTotal + $labourCharge, 2);

    // Escape strings for direct query (avoids bind_param null issues)
    $billNoE  = $db->real_escape_string($billNo);
    $dateE    = $db->real_escape_string($date);
    $vnameE   = $db->real_escape_string($vname);
    $regnoE   = $db->real_escape_string($regno);
    $labourE  = $db->real_escape_string($labour);
    $nextDateV = ($nextDate !== null) ? "'{$db->real_escape_string($nextDate)}'" : 'NULL';

    $sql = "INSERT INTO service_bills
            (bill_number,bill_date,customer_id,vehicle_name,reg_number,current_km,
             next_service_date,next_service_km,labour_name,labour_charge,spares_total,grand_total)
            VALUES
            ('$billNoE','$dateE',$custId,'$vnameE','$regnoE',$curkm,
             $nextDateV,$nextKm,'$labourE',$labourCharge,$spTotal,$grandTotal)";

    if (!$db->query($sql)) err('Bill insert failed: ' . $db->error);
    $billId = $db->insert_id;

    // Spare line items
    foreach ($spares as $sp) {
        $sName  = safeStr($sp['item_name']    ?? '');
        $spId   = safeInt($sp['spare_part_id']?? 0);
        $qty    = safeInt($sp['quantity']      ?? 1);
        $uprice = safeFloat($sp['unit_price']  ?? 0);
        $ltotal = round($qty * $uprice, 2);
        if ($sName === '' || $qty <= 0) continue;

        $sNameE = $db->real_escape_string($sName);
        if ($spId > 0) {
            $db->query("INSERT INTO bill_spare_items (bill_id,spare_part_id,item_name,quantity,unit_price,line_total) VALUES ($billId,$spId,'$sNameE',$qty,$uprice,$ltotal)");
            $db->query("UPDATE spare_parts SET quantity=GREATEST(0,quantity-$qty) WHERE id=$spId");
        } else {
            $db->query("INSERT INTO bill_spare_items (bill_id,item_name,quantity,unit_price,line_total) VALUES ($billId,'$sNameE',$qty,$uprice,$ltotal)");
        }
    }

    // Update customer service dates
    $nextDateV2 = ($nextDate !== null) ? "'{$db->real_escape_string($nextDate)}'" : 'NULL';
    $dateE2     = $db->real_escape_string($date);
    $db->query("UPDATE customers SET last_service_date='$dateE2',last_service_km=$curkm,next_service_date=$nextDateV2,next_service_km=$nextKm WHERE id=$custId");

    $db->close();
    sendJSON(['success' => true, 'id' => $billId, 'bill_number' => $billNo]);
}

function deleteBill() {
    requireAuth();
    global $body;
    $id = safeInt($body['id'] ?? $_GET['id'] ?? 0);
    if (!$id) err('ID required');
    $db = getDB();
    $db->query("DELETE FROM bill_spare_items WHERE bill_id=$id");
    $db->query("DELETE FROM service_bills WHERE id=$id");
    $db->close();
    sendJSON(['success' => true]);
}

// ============================================================
// INCOME REPORTS
// ============================================================
function incomeDaily() {
    requireAuth();
    $db   = getDB();
    $date = $db->real_escape_string(safeStr(param('date') ?: date('Y-m-d')));
    $rows = qAll($db,
        "SELECT sb.id,sb.bill_number,sb.bill_date,sb.vehicle_name,sb.labour_name,sb.grand_total,
                COALESCE(c.full_name,'Walk-in') AS cust_name
         FROM service_bills sb
         LEFT JOIN customers c ON c.id=sb.customer_id
         WHERE sb.bill_date='$date' ORDER BY sb.id");
    $db->close();
    sendJSON(['rows' => $rows, 'total' => (float)array_sum(array_column($rows,'grand_total'))]);
}

function incomeMonthly() {
    requireAuth();
    $db    = getDB();
    $month = (int)(param('month') ?: date('m'));
    $year  = (int)(param('year')  ?: date('Y'));
    $rows  = qAll($db,
        "SELECT sb.id,sb.bill_number,sb.bill_date,sb.vehicle_name,sb.labour_name,sb.grand_total,
                COALESCE(c.full_name,'Walk-in') AS cust_name
         FROM service_bills sb
         LEFT JOIN customers c ON c.id=sb.customer_id
         WHERE MONTH(sb.bill_date)=$month AND YEAR(sb.bill_date)=$year
         ORDER BY sb.bill_date,sb.id");
    $db->close();
    sendJSON(['rows' => $rows, 'total' => (float)array_sum(array_column($rows,'grand_total'))]);
}

function incomeYearly() {
    requireAuth();
    $db   = getDB();
    $year = (int)(param('year') ?: date('Y'));
    $months = qAll($db,
        "SELECT MONTH(bill_date) AS mnum, MONTHNAME(bill_date) AS mname,
                COUNT(*) AS services, SUM(grand_total) AS total
         FROM service_bills WHERE YEAR(bill_date)=$year
         GROUP BY MONTH(bill_date) ORDER BY mnum");
    $sum = qOne($db,
        "SELECT COUNT(*) AS c, COALESCE(SUM(grand_total),0) AS t
         FROM service_bills WHERE YEAR(bill_date)=$year");
    $db->close();
    $cnt = (int)($sum['c'] ?? 0);
    $tot = (float)($sum['t'] ?? 0);
    sendJSON(['months'=>$months,'total'=>$tot,'services'=>$cnt,'avg'=>$cnt>0?round($tot/$cnt,2):0]);
}
