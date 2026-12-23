<?php
/**
 * Read-only Customer Readiness & Pending Customer Actions aggregator for
 * Operations Boards (boards.php) and Notifications Inbox (inbox.php).
 * Reuses existing Logistics, Customer Center, and Project tables — zero new schema.
 */

function cpo_table_exists($db, $tableWithoutPrefix)
{
    static $cache = array();
    $full = MAIN_DB_PREFIX.$tableWithoutPrefix;
    if (array_key_exists($full, $cache)) return $cache[$full];
    $res = $db->query("SHOW TABLES LIKE '".$db->escape($full)."'");
    $cache[$full] = ($res && $db->num_rows($res) > 0);
    return $cache[$full];
}

function cpo_customer_pending_actions($db, $conf, $user)
{
    $empty = array('uploads' => array(), 'amendments' => array(), 'overdue_etas' => array(), 'total' => 0);
    if (empty($user->id) || !empty($user->socid) || !empty($user->fk_soc)) return $empty;
    $entity = !empty($conf->entity) ? (int) $conf->entity : 1;

    $uploads = array();
    $amendments = array();
    if (cpo_table_exists($db, 'cpl_shipment_public_document') && cpo_table_exists($db, 'chinaplanetlogistics')) {
        $sqlUp = "SELECT d.rowid, d.fk_shipment, d.fk_soc, d.original_name, d.date_publication, d.customer_upload_status,"
               . " l.ref AS shipment_ref, s.nom AS customer_name"
               . " FROM ".MAIN_DB_PREFIX."cpl_shipment_public_document d"
               . " INNER JOIN ".MAIN_DB_PREFIX."chinaplanetlogistics l ON l.rowid = d.fk_shipment AND l.entity = d.entity"
               . " LEFT JOIN ".MAIN_DB_PREFIX."societe s ON s.rowid = d.fk_soc"
               . " WHERE d.entity = ".$entity." AND d.status = 1 AND d.customer_visible = 1"
               . " AND d.source_origin = 'customer' AND (d.customer_upload_status IS NULL OR d.customer_upload_status = 'waiting_receive')"
               . " ORDER BY d.date_publication DESC, d.rowid DESC LIMIT 50";
        $resUp = $db->query($sqlUp);
        if ($resUp) while ($row = $db->fetch_object($resUp)) $uploads[] = $row;

        $sqlAm = "SELECT d.rowid, d.fk_shipment, d.fk_soc, d.original_name, d.response_note, d.date_response,"
               . " l.ref AS shipment_ref, s.nom AS customer_name"
               . " FROM ".MAIN_DB_PREFIX."cpl_shipment_public_document d"
               . " INNER JOIN ".MAIN_DB_PREFIX."chinaplanetlogistics l ON l.rowid = d.fk_shipment AND l.entity = d.entity"
               . " LEFT JOIN ".MAIN_DB_PREFIX."societe s ON s.rowid = d.fk_soc"
               . " WHERE d.entity = ".$entity." AND d.status = 1 AND d.customer_visible = 1"
               . " AND d.source_origin = 'staff' AND d.response_status = 'amendment_requested'"
               . " ORDER BY d.date_response DESC, d.rowid DESC LIMIT 50";
        $resAm = $db->query($sqlAm);
        if ($resAm) while ($row = $db->fetch_object($resAm)) $amendments[] = $row;
    }

    $overdueEtas = array();
    if (cpo_table_exists($db, 'chinaplanetlogistics')) {
        $today = $db->escape(date('Y-m-d'));
        $arrivedSql = '7,8,9';
        if (file_exists(DOL_DOCUMENT_ROOT.'/custom/chinaplanetlogistics/lib/chinaplanetlogistics.lib.php')) {
            require_once DOL_DOCUMENT_ROOT.'/custom/chinaplanetlogistics/lib/chinaplanetlogistics.lib.php';
            if (function_exists('chinaplanetlogistics_status_sql_list')) {
                $arrivedSql = chinaplanetlogistics_status_sql_list('arrived');
            }
        }
        $sqlEta = "SELECT l.rowid, l.ref, l.container_no, l.bl_no, l.date_eta, l.fk_soc, l.fk_statut, s.nom AS customer_name"
                . " FROM ".MAIN_DB_PREFIX."chinaplanetlogistics l"
                . " LEFT JOIN ".MAIN_DB_PREFIX."societe s ON s.rowid = l.fk_soc"
                . " WHERE l.entity = ".$entity." AND l.customer_visible = 1"
                . " AND l.date_eta IS NOT NULL AND l.date_eta <> '0000-00-00' AND l.date_eta < '".$today."'"
                . " AND (l.date_ata IS NULL OR l.date_ata = '0000-00-00')"
                . ($arrivedSql !== '' ? " AND l.fk_statut NOT IN (".$arrivedSql.")" : "")
                . " ORDER BY l.date_eta ASC LIMIT 50";
        $resEta = $db->query($sqlEta);
        if ($resEta) while ($row = $db->fetch_object($resEta)) $overdueEtas[] = $row;
    }

    return array(
        'uploads' => $uploads,
        'amendments' => $amendments,
        'overdue_etas' => $overdueEtas,
        'total' => count($uploads) + count($amendments) + count($overdueEtas),
    );
}

function cpo_customer_readiness_strip_html($db, $conf, $user, $boardId = 0, $customerId = 0, $ar = false)
{
    if (empty($user->id) || !empty($user->socid) || !empty($user->fk_soc)) return '';
    $e = function ($v) { return dol_escape_htmltag((string) $v); };
    $actions = cpo_customer_pending_actions($db, $conf, $user);
    $total = (int) $actions['total'];
    $inboxUrl = dol_buildpath('/chinaplanetoperations/tasks/inbox.php', 1).'#customer-actions';
    $shipmentsUrl = dol_buildpath('/chinaplanetlogistics/list.php', 1);
    $documentsUrl = dol_buildpath('/chinaplanetcustomercenter/documents.php', 1);
    $ccHomeUrl = dol_buildpath('/chinaplanetcustomercenter/admin_dashboard.php', 1);

    $scopeSocId = (int) $customerId;
    $projectId = 0;
    if ($boardId > 0 && cpo_table_exists($db, 'cpo_project_board') && cpo_table_exists($db, 'projet')) {
        $resB = $db->query("SELECT p.rowid AS fk_project, p.fk_soc FROM ".MAIN_DB_PREFIX."cpo_project_board pb INNER JOIN ".MAIN_DB_PREFIX."projet p ON p.rowid = pb.fk_project AND p.entity = pb.entity WHERE pb.fk_board=".(int) $boardId." AND pb.entity=".(int) $conf->entity." LIMIT 1");
        if ($resB && ($bRow = $db->fetch_object($resB))) {
            if ($scopeSocId <= 0 && !empty($bRow->fk_soc)) $scopeSocId = (int) $bRow->fk_soc;
            if (!empty($bRow->fk_project)) $projectId = (int) $bRow->fk_project;
        }
    }
    $socQuery = $scopeSocId > 0 ? '?socid='.$scopeSocId : '';

    $css = '<style>'
         . '.cpo-readiness-bar{flex:0 0 auto;display:flex;flex-wrap:wrap;align-items:center;gap:.4rem .55rem;padding:.45rem 1rem;background:rgba(15,23,42,.92);border-bottom:1px solid rgba(255,255,255,.12);color:#e2e8f0;font-size:.78rem;line-height:1.3;backdrop-filter:blur(6px)}'
         . '.cpo-readiness-bar a{display:inline-flex;align-items:center;gap:.35rem;padding:.24rem .62rem;border-radius:999px;text-decoration:none!important;font-weight:700;border:1px solid rgba(255,255,255,.18);background:rgba(255,255,255,.08);color:#f1f5f9!important;white-space:nowrap;transition:background .15s ease,border-color .15s ease}'
         . '.cpo-readiness-bar a:hover{background:rgba(255,255,255,.18);border-color:rgba(255,255,255,.35)}'
         . '.cpo-readiness-bar a.is-warn{background:rgba(245,158,11,.2);border-color:rgba(251,191,36,.5);color:#fde68a!important}'
         . '.cpo-readiness-bar a.is-ok{background:rgba(16,185,129,.2);border-color:rgba(52,211,153,.45);color:#a7f3d0!important}'
         . '.cpo-readiness-bar .cpo-rb-spacer{flex:1 1 auto}'
         . '.cpo-readiness-bar .cpo-rb-label{font-weight:800;color:#94a3b8;letter-spacing:.02em}'
         . '@media(max-width:780px){.cpo-readiness-bar{padding:.45rem .65rem}.cpo-readiness-bar .cpo-rb-spacer{display:none}}'
         . '</style>';

    $html = $css.'<nav class="cpo-readiness-bar" aria-label="'.($ar ? 'جاهزية العميل وروابط سريعة' : 'Customer readiness and quick links').'">';
    $html .= '<span class="cpo-rb-label">'.($ar ? 'بوابة العميل:' : 'Customer Loop:').'</span>';
    $pillClass = $total > 0 ? 'is-warn' : 'is-ok';
    $pillText = $ar
        ? ($total > 0 ? $total.' إجراءات عميل بانتظار المراجعة' : 'لا توجد إجراءات معلقة')
        : ($total > 0 ? $total.' customer action'.($total === 1 ? '' : 's').' waiting' : '0 customer actions waiting');
    $html .= '<a class="'.$pillClass.'" href="'.$e($inboxUrl).'">'.($total > 0 ? '● ' : '✓ ').$e($pillText).'</a>';

    if ($boardId > 0 && $projectId > 0) {
        $pubUrl = dol_buildpath('/chinaplanetoperations/tasks/board_publication.php', 1).'?id='.(int) $boardId;
        $html .= '<a href="'.$e($pubUrl).'">'.($ar ? 'نشر المهام' : 'Publish Tasks').'</a>';
    }
    $html .= '<span class="cpo-rb-spacer"></span>';
    $html .= '<a href="'.$e($shipmentsUrl.$socQuery).'">'.($ar ? 'الشحنات' : 'Shipments').'</a>';
    $html .= '<a href="'.$e($documentsUrl.$socQuery).'">'.($ar ? 'المستندات' : 'Documents').'</a>';
    if ($scopeSocId > 0) {
        $stmtUrl = dol_buildpath('/chinaplanetoperations/tasks/account.php', 1).'?customer='.$scopeSocId.($projectId > 0 ? '&project='.$projectId : '');
        $html .= '<a href="'.$e($stmtUrl).'">'.($ar ? 'كشف الحساب' : 'Statement').'</a>';
    } else {
        $stmtUrl = dol_buildpath('/chinaplanetcustomercenter/balance.php', 1);
        $html .= '<a href="'.$e($stmtUrl).'">'.($ar ? 'كشف الحساب' : 'Statements').'</a>';
    }
    $html .= '<a href="'.$e($ccHomeUrl.$socQuery).'">'.($ar ? 'معاينة مركز العميل' : 'Customer Center').'</a>';
    $html .= '</nav>';
    return $html;
}

function cpo_customer_pending_actions_panel_html($db, $conf, $user, $ar = false)
{
    if (empty($user->id) || !empty($user->socid) || !empty($user->fk_soc)) return '';
    $e = function ($v) { return dol_escape_htmltag((string) $v); };
    $actions = cpo_customer_pending_actions($db, $conf, $user);
    $total = (int) $actions['total'];
    $uploadsCount = count($actions['uploads']);
    $amendCount = count($actions['amendments']);
    $etaCount = count($actions['overdue_etas']);
    $cardBase = dol_buildpath('/chinaplanetlogistics/card.php', 1).'?id=';

    $css = '<style>'
         . '@media(min-width:781px){'
         . '#id-container{display:flex!important;align-items:stretch!important;width:100%!important;max-width:100%!important;box-sizing:border-box;overflow-x:clip}'
         . '#id-container>.side-nav,#id-left{display:block!important;visibility:visible!important;position:sticky!important;top:0!important;flex:0 0 230px!important;width:230px!important;min-width:230px!important;max-width:230px!important;height:auto!important;max-height:100vh!important;overflow-y:auto!important;float:none!important;margin:0!important;z-index:5!important;box-sizing:border-box;border-inline-end:1px solid #d5e4ea;background:#f8fafc}'
         . '#id-left .vmenu{width:100%!important;box-sizing:border-box;background:transparent!important}'
         . '#id-right{flex:1 1 0%!important;min-width:0!important;width:auto!important;max-width:none!important;margin:0!important;padding:16px 24px!important;float:none!important;box-sizing:border-box}'
         . '#id-right .fiche,#id-right .cpo-page{width:100%!important;max-width:1280px!important;margin:0 auto!important;padding:0!important;box-sizing:border-box}'
         . '}'
         . '.cpo-ca-panel{margin:1.25rem 0 2rem;padding:1.25rem;border:1px solid #d5e4ea;border-radius:16px;background:#fff;box-shadow:0 8px 24px rgba(24,59,77,.07);font-family:inherit;color:#152535;box-sizing:border-box}'
         . '.cpo-ca-panel *{box-sizing:border-box}'
         . '.cpo-ca-head{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.75rem;padding-bottom:.95rem;margin-bottom:1rem;border-bottom:1px solid #e3edf1}'
         . '.cpo-ca-head h2{margin:0;font-size:1.25rem;line-height:1.3;color:#102f49;display:flex;align-items:center;gap:.55rem}'
         . '.cpo-ca-count{display:inline-flex;align-items:center;justify-content:center;min-width:1.75rem;height:1.75rem;padding:0 .5rem;border-radius:999px;background:#fff4d8;color:#825300;border:1px solid #ecd086;font-size:.85rem;font-weight:800}'
         . '.cpo-ca-count.is-zero{background:#e6f5ec;color:#156d3d;border-color:#b7dec6}'
         . '.cpo-ca-pills{display:flex;flex-wrap:wrap;gap:.4rem}'
         . '.cpo-ca-pill{display:inline-flex;align-items:center;gap:.35rem;padding:.24rem .65rem;border-radius:999px;background:#f2f6f8;color:#3d5b6b;font-size:.78rem;font-weight:700}'
         . '.cpo-ca-pill b{color:#102f49}'
         . '.cpo-ca-pill.is-upload{background:#e6f4f7;color:#0e6277}'
         . '.cpo-ca-pill.is-amend{background:#fdecea;color:#a33022}'
         . '.cpo-ca-pill.is-eta{background:#fff4d8;color:#825300}'
         . '.cpo-ca-group{margin-top:1.15rem}'
         . '.cpo-ca-group:first-of-type{margin-top:0}'
         . '.cpo-ca-group h3{margin:0 0 .55rem;font-size:.88rem;letter-spacing:.03em;text-transform:uppercase;color:#4f6875;font-weight:800}'
         . '.cpo-ca-list{display:grid;gap:.6rem}'
         . '.cpo-ca-card{display:flex;align-items:center;justify-content:space-between;gap:1rem;padding:.85rem 1rem;border:1px solid #dde8ed;border-inline-start:4px solid #0e6277;border-radius:12px;background:#f9fcfe;transition:border-color .15s ease,box-shadow .15s ease}'
         . '.cpo-ca-card:hover{border-color:#b6d1dc;box-shadow:0 4px 14px rgba(24,59,77,.07)}'
         . '.cpo-ca-card.is-amend{border-inline-start-color:#c93b2b;background:#fffaf9}'
         . '.cpo-ca-card.is-eta{border-inline-start-color:#d49a27;background:#fffdf6}'
         . '.cpo-ca-body{min-width:0;flex:1 1 auto;display:grid;gap:.2rem}'
         . '.cpo-ca-title{font-size:.94rem;color:#102f49;line-height:1.4;overflow-wrap:anywhere}'
         . '.cpo-ca-title strong{font-weight:800}'
         . '.cpo-ca-meta{font-size:.82rem;color:#556f7c;line-height:1.4;overflow-wrap:anywhere}'
         . '.cpo-ca-btn{flex:0 0 auto;display:inline-flex;align-items:center;justify-content:center;gap:.35rem;min-height:36px;padding:.4rem .9rem;border-radius:8px;background:#0e6277;color:#fff!important;border:1px solid #0e6277;font-size:.82rem;font-weight:700;text-decoration:none!important;white-space:nowrap}'
         . '.cpo-ca-btn:hover{background:#0b4f61}'
         . '.cpo-ca-empty{margin:0;padding:1.25rem;border:1px dashed #c8dce3;border-radius:12px;background:#f7fbfc;color:#4f6875;text-align:center;font-size:.92rem}'
         . '@media(max-width:640px){.cpo-ca-panel{padding:1rem}.cpo-ca-card{flex-direction:column;align-items:stretch;gap:.65rem}.cpo-ca-btn{width:100%}}'
         . '</style>';

    $html = $css.'<section id="customer-actions" class="cpo-ca-panel">';
    $html .= '<div class="cpo-ca-head"><h2>'.($ar ? 'إجراءات العملاء بانتظار المراجعة' : 'Customer Actions Waiting').' <span class="cpo-ca-count'.($total === 0 ? ' is-zero' : '').'">'.$total.'</span></h2>';
    if ($total > 0) {
        $html .= '<div class="cpo-ca-pills">'
               . '<span class="cpo-ca-pill is-upload">'.($ar ? 'ملفات مرفوعة' : 'Uploads').': <b>'.$uploadsCount.'</b></span>'
               . '<span class="cpo-ca-pill is-amend">'.($ar ? 'طلبات تعديل' : 'Amendments').': <b>'.$amendCount.'</b></span>'
               . '<span class="cpo-ca-pill is-eta">'.($ar ? 'وصول متأخر' : 'Overdue ETA').': <b>'.$etaCount.'</b></span>'
               . '</div>';
    }
    $html .= '</div>';

    if ($total === 0) {
        $html .= '<p class="cpo-ca-empty">'.($ar ? 'لا توجد ملفات مرفوعة أو طلبات تعديل أو تأخيرات وصول غير مؤكدة.' : 'All clear — no pending customer uploads, amendment requests, or overdue unconfirmed ETAs.').'</p></section>';
        return $html;
    }

    if ($uploadsCount > 0) {
        $html .= '<div class="cpo-ca-group"><h3>'.($ar ? 'ملفات رفعها العملاء (بانتظار الاستلام)' : 'Customer Uploads Waiting Receipt').'</h3><div class="cpo-ca-list">';
        foreach ($actions['uploads'] as $row) {
            $url = $cardBase.(int) $row->fk_shipment.'#shipment-files-manager';
            $dt = !empty($row->date_publication) ? date('d M Y H:i', strtotime((string) $row->date_publication)) : '';
            $html .= '<article class="cpo-ca-card is-upload"><div class="cpo-ca-body">'
                   . '<div class="cpo-ca-title"><strong><bdi dir="auto">'.$e($row->customer_name ?: 'Customer').'</bdi></strong> · <bdi>'.$e($row->original_name).'</bdi></div>'
                   . '<div class="cpo-ca-meta"><bdi>'.$e($row->shipment_ref).'</bdi> · '.($ar ? 'بانتظار الاستلام' : 'Waiting to be received').($dt !== '' ? ' · <bdi dir="ltr">'.$e($dt).'</bdi>' : '').'</div>'
                   . '</div><a class="cpo-ca-btn" href="'.$e($url).'">'.($ar ? 'مراجعة الملف' : 'Review file').'</a></article>';
        }
        $html .= '</div></div>';
    }

    if ($amendCount > 0) {
        $html .= '<div class="cpo-ca-group"><h3>'.($ar ? 'طلبات تعديل المستندات' : 'Document Amendment Requests').'</h3><div class="cpo-ca-list">';
        foreach ($actions['amendments'] as $row) {
            $url = $cardBase.(int) $row->fk_shipment.'#shipment-files-manager';
            $html .= '<article class="cpo-ca-card is-amend"><div class="cpo-ca-body">'
                   . '<div class="cpo-ca-title"><strong><bdi dir="auto">'.$e($row->customer_name ?: 'Customer').'</bdi></strong> · <bdi>'.$e($row->original_name).'</bdi></div>'
                   . '<div class="cpo-ca-meta"><bdi>'.$e($row->shipment_ref).'</bdi>'.(!empty($row->response_note) ? ' · <bdi dir="auto">'.$e($row->response_note).'</bdi>' : '').'</div>'
                   . '</div><a class="cpo-ca-btn" href="'.$e($url).'">'.($ar ? 'فتح الشحنة' : 'Open shipment').'</a></article>';
        }
        $html .= '</div></div>';
    }

    if ($etaCount > 0) {
        $html .= '<div class="cpo-ca-group"><h3>'.($ar ? 'شحنات تجاوزت موعد الوصول المتوقع' : 'Overdue Unconfirmed ETAs').'</h3><div class="cpo-ca-list">';
        foreach ($actions['overdue_etas'] as $row) {
            $daysOver = max(1, (int) ceil((time() - strtotime((string) $row->date_eta)) / 86400));
            $etaFmt = !empty($row->date_eta) ? date('d M Y', strtotime((string) $row->date_eta)) : '';
            $url = $cardBase.(int) $row->rowid;
            $html .= '<article class="cpo-ca-card is-eta"><div class="cpo-ca-body">'
                   . '<div class="cpo-ca-title"><strong><bdi>'.$e($row->ref).'</bdi></strong>'.(!empty($row->customer_name) ? ' · <bdi dir="auto">'.$e($row->customer_name).'</bdi>' : '').'</div>'
                   . '<div class="cpo-ca-meta">'.($ar ? 'تأخر '.$daysOver.' يوم عن الموعد المتوقع ('.$e($etaFmt).')' : 'ETA passed '.$daysOver.'d ago ('.$e($etaFmt).') — arrival not confirmed')
                   . (empty($row->bl_no) ? ($ar ? ' · رقم البوليصة مفقود' : ' · BL missing') : '')
                   . '</div></div><a class="cpo-ca-btn" href="'.$e($url).'">'.($ar ? 'تحديث الشحنة' : 'Update shipment').'</a></article>';
        }
        $html .= '</div></div>';
    }

    $html .= '</section>';
    return $html;
}
