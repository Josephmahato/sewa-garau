<?php
// search-query.php — Sewa Garau search logic
// Self-contained: includes its own config.php dependency

require 'config.php';

// ── Read GET params ──────────────────────────────────────
$tag      = isset($_GET['tag'])      ? trim($_GET['tag'])      : '';
$location = isset($_GET['location']) ? trim($_GET['location']) : '';
$q        = isset($_GET['q'])        ? trim($_GET['q'])        : '';

// ── Build query pieces ───────────────────────────────────
$join_filter = "";
$conditions  = [];
$params      = [];
$types       = "";

// Only join the filter-side tag table when we actually need to filter by tag/q
if ($tag !== '' || $q !== '') {
    $join_filter = "LEFT JOIN worker_tags wt_filter ON w.id = wt_filter.worker_id";
}

// ── Base SQL ─────────────────────────────────────────────
$sql = "SELECT 
            w.id AS worker_id,
            u.name,
            w.location,
            u.profile_photo,
            w.avg_rating,
            GROUP_CONCAT(DISTINCT wt_all.tag_name ORDER BY wt_all.tag_name SEPARATOR ', ') AS tags
        FROM workers w
        JOIN users u ON w.user_id = u.id
        LEFT JOIN worker_tags wt_all ON w.id = wt_all.worker_id
        $join_filter
        WHERE 1=1";

// ── Add conditions dynamically ───────────────────────────
if ($tag !== '') {
    $conditions[] = "wt_filter.tag_name = ?";
    $params[]     = $tag;
    $types       .= "s";
}

if ($location !== '') {
    $conditions[] = "w.location = ?";
    $params[]     = $location;
    $types       .= "s";
}

if ($q !== '') {
    $conditions[] = "wt_filter.tag_name LIKE ?";
    $params[]     = '%' . $q . '%';
    $types       .= "s";
}

if (!empty($conditions)) {
    $sql .= " AND " . implode(" AND ", $conditions);
}

$sql .= " GROUP BY w.id, u.name, w.location, u.profile_photo, w.avg_rating
          ORDER BY w.avg_rating DESC, u.name ASC";

// ── Execute ──────────────────────────────────────────────
$stmt = $conn->prepare($sql);

if (!$stmt) {
    error_log('Search query prepare failed: ' . $conn->error);
    $workers = [];
    return;
}

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();

$workers = [];
while ($row = $result->fetch_assoc()) {
    $workers[] = $row;
}

$stmt->close();