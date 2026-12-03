<?php

declare(strict_types=1);

// Read-only ERD generator. It queries information_schema and writes editable HTML/SVG sources.
$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = getenv('DB_PORT') ?: '3306';
$database = getenv('DB_DATABASE') ?: 'barangay_donation_system';
$username = getenv('DB_USERNAME') ?: 'root';
$password = getenv('DB_PASSWORD') ?: '';

$pdo = new PDO("mysql:host={$host};port={$port};dbname={$database}", $username, $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$tableRows = $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME")->fetchAll();
$tables = [];
foreach ($tableRows as $row) {
    $name = $row['TABLE_NAME'];
    $stmt = $pdo->prepare("SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_KEY, COLUMN_DEFAULT, EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION");
    $stmt->execute([$name]);
    $tables[$name] = ['name' => $name, 'columns' => $stmt->fetchAll()];
}

$foreignKeys = $pdo->query("SELECT TABLE_NAME, COLUMN_NAME, CONSTRAINT_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY TABLE_NAME, ORDINAL_POSITION")->fetchAll();

$payload = ['database' => $database, 'generated_at' => date(DATE_ATOM), 'tables' => array_values($tables), 'foreign_keys' => $foreignKeys];
$root = dirname(__DIR__, 2);
$dir = __DIR__;
file_put_contents($dir . '/schema.json', json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

function e(string $value): string { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function groupFor(string $name): string {
    $groups = [
        'Identity & security' => ['users','roles','security_permissions','security_permission_user','user_security_profiles','security_activity_events'],
        'Workspaces' => ['workspaces','workspace_memberships','workspace_backfill_issues'],
        'Donations' => ['donors','contributions','contribution_items','contribution_evidence','campaigns','donations','cash_transactions','legacy_donors'],
        'Inventory' => ['inventory_categories','inventory_subcategories','inventory_units','inventory_items','inventory_stock_movements'],
        'Fund requests' => ['cash_disbursements','disbursement_vouchers','cash_disbursement_payments','dv_number_sequences'],
        'Bank reconciliation' => ['bank_reconciliations','bank_ledger_entries','bank_withdrawal_disbursement_matches','reconciliation_discrepancies'],
        'Location reference' => ['regions','provinces','cities','barangays'],
        'Framework' => ['cache','cache_locks','failed_jobs','job_batches','jobs','migrations','sessions','password_reset_tokens'],
    ];
    foreach ($groups as $label => $members) if (in_array($name, $members, true)) return $label;
    return 'Other';
}

$names = array_keys($tables);
$index = array_flip($names);
$keyColumns = [];
foreach ($tables as $name => $table) {
    $keyColumns[$name] = array_values(array_filter($table['columns'], static fn(array $c): bool => $c['COLUMN_KEY'] === 'PRI' || $c['COLUMN_KEY'] === 'UNI' || in_array($c['COLUMN_NAME'], array_column(array_filter($foreignKeys, static fn(array $f): bool => $f['TABLE_NAME'] === $name), 'COLUMN_NAME'), true)));
}

$style = <<<'CSS'
@page{size:11in 8.5in landscape;margin:0}*{box-sizing:border-box}html,body{margin:0;background:#e9e9e9;font-family:Arial,Helvetica,sans-serif;color:#111}.page{width:1056px;height:816px;background:#fff;position:relative;overflow:hidden;page-break-after:always;padding:19px 22px}.page:last-child{page-break-after:auto}.title{font-size:17px;font-weight:700;margin:0 0 2px}.subtitle{font-size:8px;color:#555;margin:0 0 5px}.legend{position:absolute;right:22px;top:20px;font-size:7px;color:#444}.legend b{background:#111;color:#fff;padding:2px 4px}.canvas{position:relative;width:1012px;height:755px}.canvas svg{position:absolute;inset:0;width:100%;height:100%;z-index:0}.card{position:absolute;background:#fff;border:1px solid #222;border-radius:2px;z-index:1;overflow:hidden}.card h3{margin:0;padding:3px 4px;background:#20262b;color:#fff;font-size:7px;line-height:1.05;white-space:nowrap}.card table{border-collapse:collapse;width:100%}.card td{font-size:5.4px;line-height:1.05;padding:1px 2px;border-top:1px solid #ddd;white-space:nowrap}.card td.mark{width:18px;color:#444;font-weight:700}.card td.col{font-weight:600}.card td.type{color:#555;font-size:5px}.overview .card{width:136px;min-height:76px}.overview .card td{font-size:5.3px}.overview .card td.type{font-size:4.8px}.detail .card{position:relative;display:inline-block;vertical-align:top;width:495px;margin:0 9px 12px 0}.detail .card h3{font-size:9px;padding:4px 5px}.detail .card td{font-size:7px;padding:2px 3px;line-height:1.08}.detail .card td.type{font-size:6.4px}.detail .group-title{font-size:11px;font-weight:700;color:#20262b;border-bottom:1px solid #222;margin:0 0 5px;padding-bottom:2px}.detail .columns{column-count:2;column-gap:5px}.foot{position:absolute;bottom:8px;right:22px;font-size:6.5px;color:#666}.note{position:absolute;bottom:8px;left:22px;font-size:6.5px;color:#555;max-width:760px}.module{font-size:6px;fill:#555}.edge{stroke:#777;stroke-width:.55;fill:none;opacity:.72}.edge:hover{stroke:#111;opacity:1}.edge-label{font-size:5px;fill:#555}
CSS;
$style .= '.page{height:700px}.canvas{height:650px}';

$marker = '<defs><marker id="crow" markerWidth="8" markerHeight="8" refX="7" refY="4" orient="auto"><path d="M0,0 L7,4 L0,8 M0,4 L7,4" fill="none" stroke="#666" stroke-width="0.8"/></marker><marker id="one" markerWidth="6" markerHeight="6" refX="5" refY="3" orient="auto"><circle cx="3" cy="3" r="2" fill="#fff" stroke="#666" stroke-width=".7"/></marker></defs>';

// Compact overview: every live table is shown; rows are the exact PK/UK/FK columns.
$cols = 7; $cardW = 136; $cardH = 76; $gapX = 8; $gapY = 12;
$positions = [];
foreach ($names as $i => $name) { $x = ($i % $cols) * ($cardW + $gapX); $y = intdiv($i, $cols) * ($cardH + $gapY) + 10; $positions[$name] = [$x, $y]; }
$svg = '<svg viewBox="0 0 1012 755">' . $marker;
foreach ($foreignKeys as $fk) {
    if (!isset($positions[$fk['TABLE_NAME']], $positions[$fk['REFERENCED_TABLE_NAME']])) continue;
    [$sx,$sy] = $positions[$fk['TABLE_NAME']]; [$tx,$ty] = $positions[$fk['REFERENCED_TABLE_NAME']];
    $x1=$sx+$cardW/2; $y1=$sy+$cardH/2; $x2=$tx+$cardW/2; $y2=$ty+$cardH/2;
    $svg .= '<path class="edge" marker-start="url(#crow)" marker-end="url(#one)" d="M'.round($x1,1).','.round($y1,1).' L'.round($x2,1).','.round($y2,1).'"/>';
}
$svg .= '</svg>';
$html = '<!doctype html><html><head><meta charset="utf-8"><title>BDMS Complete ERD Overview</title><style>'.$style.'</style></head><body><section class="page overview"><h1 class="title">Barangay Donation Management System — Complete ERD Overview</h1><p class="subtitle">Live MySQL schema · '.count($tables).' tables · '.array_sum(array_map(static fn(array $t): int => count($t['columns']), $tables)).' columns · '.count($foreignKeys).' physical foreign keys</p><div class="legend"><b>PK</b> primary key &nbsp; <b>FK</b> foreign key &nbsp; ○ one &nbsp; crow-foot many</div><div class="canvas">'.$svg;
foreach ($names as $name) {
    [$x,$y] = $positions[$name]; $rows=''; $fkNames = array_column(array_filter($foreignKeys, static fn(array $f): bool => $f['TABLE_NAME'] === $name), 'COLUMN_NAME'); foreach ($keyColumns[$name] as $c) { $isFk = in_array($c['COLUMN_NAME'], $fkNames, true); $mark = $isFk ? ($c['COLUMN_KEY']==='PRI'?'PK/FK':'FK') : ($c['COLUMN_KEY']==='PRI'?'PK':'UK'); $rows .= '<tr><td class="mark">'.$mark.'</td><td class="col">'.e($c['COLUMN_NAME']).'</td><td class="type">'.e($c['COLUMN_TYPE']).'</td></tr>'; }
    $html .= '<div class="card" style="left:'.$x.'px;top:'.$y.'px"><h3>'.e($name).'</h3><table>'.$rows.'</table></div>';
}
$html .= '</div><p class="note">This one-page overview shows every live table and every key column. Complete non-key columns are in the detailed source/PDF.</p><div class="foot">Short bond · landscape · overview</div></section></body></html>';
file_put_contents($dir . '/erd-overview-source.html', $html);

// Detailed source: exact columns from information_schema, paginated for readability.
$detailed = '<!doctype html><html><head><meta charset="utf-8"><title>BDMS Complete ERD Detailed</title><style>'.$style.'</style></head><body>';
$perPage = 2; $chunks = array_chunk(array_values($tables), $perPage);
foreach ($chunks as $pageNo => $chunk) {
    $detailed .= '<section class="page detail"><h1 class="title">Barangay Donation Management System — Complete ERD Detail</h1><p class="subtitle">Exact live schema columns and key markers · page '.($pageNo+1).' of '.count($chunks).'</p><div class="columns">';
    foreach ($chunk as $table) {
        $rows=''; foreach ($table['columns'] as $c) { $isFk = in_array($c['COLUMN_NAME'], array_column(array_filter($foreignKeys, static fn(array $f): bool => $f['TABLE_NAME']===$table['name']), 'COLUMN_NAME'), true); $mark=$isFk ? ($c['COLUMN_KEY']==='PRI'?'PK/FK':'FK') : ($c['COLUMN_KEY']==='PRI'?'PK':($c['COLUMN_KEY']==='UNI'?'UK':'')); $nullable=$c['IS_NULLABLE']==='YES'?' NULL':''; $default=$c['COLUMN_DEFAULT']!==null?' DEFAULT '.(string)$c['COLUMN_DEFAULT']:''; $extra=$c['EXTRA']!==''?' '.$c['EXTRA']:''; $rows.='<tr><td class="mark">'.e($mark).'</td><td class="col">'.e($c['COLUMN_NAME']).'</td><td class="type">'.e($c['COLUMN_TYPE'].$nullable.$default.$extra).'</td></tr>'; }
        $detailed.='<div class="card"><h3>'.e($table['name']).' <span style="font-weight:normal">('.e(groupFor($table['name'])).')</span></h3><table>'.$rows.'</table></div>';
    }
    $detailed .= '</div><p class="note">PK = primary key; FK = physical foreign key; UK = unique key. Framework and compatibility tables are included because they exist in the live schema.</p><div class="foot">Short bond · landscape · detailed '.($pageNo+1).'/'.count($chunks).'</div></section>';
}
$detailed .= '</body></html>';
file_put_contents($dir . '/erd-detailed-source.html', $detailed);
echo json_encode(['tables'=>count($tables),'columns'=>array_sum(array_map(static fn(array $t): int => count($t['columns']), $tables)),'foreign_keys'=>count($foreignKeys),'overview'=>$dir.'/erd-overview-source.html','detailed'=>$dir.'/erd-detailed-source.html'], JSON_PRETTY_PRINT).PHP_EOL;
