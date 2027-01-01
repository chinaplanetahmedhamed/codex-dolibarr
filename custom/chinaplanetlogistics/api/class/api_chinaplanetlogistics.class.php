<?php

use Luracast\Restler\RestException;

require_once DOL_DOCUMENT_ROOT.'/api/class/api.class.php';
require_once DOL_DOCUMENT_ROOT.'/custom/chinaplanetlogistics/class/chinaplanetlogistics.class.php';
require_once DOL_DOCUMENT_ROOT.'/custom/chinaplanetcustomercenter/lib/portal.lib.php';

/**
 * REST API for China Planet Logistics shipments and shipment document repository.
 *
 * @access protected
 * @class DolibarrApiAccess {@requires user,external}
 */
class ChinaplanetlogisticsApi extends DolibarrApi
{
    const MAX_UPLOAD_BYTES = 209715200; // 200 MB matching staff upload policy

    public function __construct()
    {
        global $db;
        $this->db = $db;
    }

    /**
     * List and search logistics shipments.
     *
     * @param string $query Optional search filter (ref, container_no, booking_no, vessel_name, customer name)
     * @param int    $socid Optional filter by customer thirdparty ID
     * @param int    $limit Maximum records to return (1..100, default 50)
     * @return array List of shipment records
     *
     * @url GET shipments
     * @url GET /
     */
    public function listShipments($query = '', $socid = 0, $limit = 50)
    {
        $user = DolibarrApiAccess::$user;
        if (!$user || !empty($user->socid) || (!$user->hasRight('chinaplanetlogistics', 'read') && empty($user->admin))) {
            throw new RestException(403, 'Permission denied: read access required for logistics shipments');
        }

        $limit = min(max((int) $limit, 1), 100);
        global $conf;
        $entity = !empty($conf->entity) ? (int) $conf->entity : 0;
        if ($entity <= 0) {
            throw new RestException(500, 'Active entity is unavailable');
        }

        $sql = "SELECT s.rowid AS id, s.ref, s.fk_soc, c.nom AS socname, s.booking_no, s.voyage_no, s.vessel_name,";
        $sql .= " s.port_loading AS origin_port, s.port_destination AS destination_port, s.container_no,";
        $sql .= " s.container_type, s.nb_containers, s.fk_statut AS status, s.date_eta, s.date_etd";
        $sql .= " FROM ".MAIN_DB_PREFIX."chinaplanetlogistics s";
        $sql .= " LEFT JOIN ".MAIN_DB_PREFIX."societe c ON c.rowid = s.fk_soc";
        $sql .= " WHERE s.entity = ".(int) $entity;

        $socid = (int) $socid;
        if ($socid > 0) {
            $sql .= " AND s.fk_soc = ".$socid;
        }

        $query = trim((string) $query);
        if ($query !== '') {
            $clean = $this->db->escape($query);
            $sql .= " AND (s.ref LIKE '%".$clean."%' OR s.booking_no LIKE '%".$clean."%' OR s.container_no LIKE '%".$clean."%' OR s.vessel_name LIKE '%".$clean."%' OR c.nom LIKE '%".$clean."%')";
        }

        $sql .= " ORDER BY s.rowid DESC LIMIT ".(int) $limit;

        $resql = $this->db->query($sql);
        if (!$resql) {
            dol_syslog('ChinaPlanetLogistics API shipment list query failed: '.$this->db->lasterror(), LOG_ERR);
            throw new RestException(500, 'Could not load shipments');
        }

        $items = array();
        while ($row = $this->db->fetch_object($resql)) {
            $items[] = array(
                'id' => (string) $row->id,
                'ref' => (string) $row->ref,
                'fk_soc' => (string) $row->fk_soc,
                'socname' => (string) ($row->socname ?? ''),
                'booking_no' => (string) ($row->booking_no ?? ''),
                'voyage_no' => (string) ($row->voyage_no ?? ''),
                'vessel_name' => (string) ($row->vessel_name ?? ''),
                'origin_port' => (string) ($row->origin_port ?? ''),
                'destination_port' => (string) ($row->destination_port ?? ''),
                'container_no' => (string) ($row->container_no ?? ''),
                'container_type' => (string) ($row->container_type ?? ''),
                'nb_containers' => (string) ($row->nb_containers ?? ''),
                'status' => (string) ($row->status ?? ''),
                'date_eta' => $row->date_eta ? $this->db->jdate($row->date_eta) : null,
                'date_etd' => $row->date_etd ? $this->db->jdate($row->date_etd) : null,
            );
        }

        return $items;
    }

    /**
     * Fetch a single logistics shipment by ID or reference.
     *
     * @param string $id Shipment numeric ID or reference string (e.g. 'VS-20260920CG')
     * @return array Shipment details
     *
     * @url GET shipments/{id}
     */
    public function getShipment($id)
    {
        $user = DolibarrApiAccess::$user;
        if (!$user || !empty($user->socid) || (!$user->hasRight('chinaplanetlogistics', 'read') && empty($user->admin))) {
            throw new RestException(403, 'Permission denied: read access required for logistics shipments');
        }

        $shipment = new ChinaPlanetLogistics($this->db);
        $result = is_numeric($id) ? $shipment->fetch((int) $id) : $shipment->fetch(0, $id);
        if ($result <= 0 || empty($shipment->id)) {
            throw new RestException(404, "Shipment '".$id."' was not found");
        }

        return $this->shipmentDetails($shipment);
    }

    private function shipmentDetails($shipment)
    {
        return array(
            'id' => (string) $shipment->id,
            'ref' => (string) $shipment->ref,
            'fk_soc' => (string) $shipment->fk_soc,
            'container_no' => (string) $shipment->container_no,
            'container_type' => (string) $shipment->container_type,
            'nb_containers' => (string) $shipment->nb_containers,
            'booking_no' => (string) $shipment->booking_no,
            'bl_no' => (string) $shipment->bl_no,
            'shipping_line' => (string) $shipment->shipping_line,
            'vessel_name' => (string) $shipment->vessel_name,
            'voyage_no' => (string) $shipment->voyage_no,
            'port_loading' => (string) $shipment->port_loading,
            'port_destination' => (string) $shipment->port_destination,
            'date_etd' => $shipment->date_etd,
            'date_atd' => $shipment->date_atd,
            'date_eta' => $shipment->date_eta,
            'date_ata' => $shipment->date_ata,
            'status' => (string) $shipment->fk_statut,
            'notes' => (string) $shipment->notes,
            'customer_note' => (string) $shipment->customer_note,
        );
    }

    /**
     * Partially update a shipment. Email is opt-in, after a published status change.
     *
     * @param string $id Shipment rowid or reference
     * @param array $request_data Shipment fields, audit metadata and optional send_status_email (0 or 1)
     * @return array Saved shipment with status_changed (from/to or null)
     *
     * @url PUT shipments/{id}
     */
    public function updateShipment($id, $request_data = null)
    {
        $user = DolibarrApiAccess::$user;
        if (!$user || !empty($user->socid) || (!$user->hasRight('chinaplanetlogistics', 'write') && empty($user->admin))) {
            throw new RestException(403, 'Permission denied: write access required to update logistics shipments');
        }

        $fields = $this->shipmentFields($request_data, false);
        $sendEmail = !empty($fields['send_status_email']);
        unset($fields['send_status_email']);
        $manualRef = $fields['manual_ref'] ?? null;
        $shipment = new ChinaPlanetLogistics($this->db);
        $entity = $this->shipmentEntity();
        $id = trim((string) $id);
        $byId = ctype_digit($id);
        $where = $byId ? 'rowid='.(int) $id : "ref='".$this->db->escape($id)."'";

        // The model writes a full row. Lock before hydrating it, including on ref lookups.
        if (!$this->db->begin()) throw new RestException(500, 'Could not start shipment update');
        try {
            $lock = $this->db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."chinaplanetlogistics WHERE entity=".$entity." AND ".$where." FOR UPDATE");
            if (!$lock) throw new RestException(500, 'Could not lock shipment');
            $row = $this->db->fetch_object($lock);
            if (!$row) throw new RestException(404, 'Shipment not found');
            $result = $byId ? $shipment->fetch((int) $id) : $shipment->fetch(0, $id);
            if ($result < 0) throw new RestException(500, 'Could not load shipment');
            if (!$result || (int) $shipment->id !== (int) $row->rowid) throw new RestException(404, 'Shipment not found');
            foreach ($fields as $key => $value) $shipment->$key = $value;
            if ($shipment->update($user, 0, $manualRef) <= 0) throw new RestException(500, 'Shipment update failed');
            $change = $shipment->last_status_change;
            $saved = $this->savedShipment($shipment->id);
            if (!$this->db->commit()) throw new RestException(500, 'Could not commit shipment update');
        } catch (Throwable $e) {
            $this->db->rollback();
            throw $e;
        }

        $response = $this->shipmentDetails($saved);
        $response['status_changed'] = $change;
        $response['freetime_days'] = (int) $saved->freetime_days;
        $response['freetime_start'] = $saved->freetime_start;
        $response['freetime_end'] = $saved->freetime_end;
        $response['customer_visible'] = (int) $saved->customer_visible;
        if ($sendEmail) $response['status_email'] = $this->shipmentStatusEmail($shipment, $user);
        return $response;
    }

    /**
     * Alias with a distinct Swagger operation ID for partial updates.
     *
     * @param string $id Shipment rowid or reference
     * @param array $request_data Shipment fields and audit metadata
     * @return array Saved shipment with status change information
     *
     * @url PATCH shipments/{id}
     */
    public function patchShipment($id, $request_data = null)
    {
        return $this->updateShipment($id, $request_data);
    }

    /**
     * Create an audited shipment for an active customer.
     *
     * @param array $request_data Required fk_soc, optional shipment fields and audit metadata
     * @return array Saved shipment details
     *
     * @url POST shipments
     */
    public function createShipment($request_data = null)
    {
        $user = DolibarrApiAccess::$user;
        if (!$user || !empty($user->socid) || (!$user->hasRight('chinaplanetlogistics', 'write') && empty($user->admin))) {
            throw new RestException(403, 'Permission denied: write access required to create logistics shipments');
        }

        $fields = $this->shipmentFields($request_data, true);
        if (empty($fields['fk_soc'])) throw new RestException(400, 'fk_soc is required');
        $entity = $this->shipmentEntity();
        $shipment = new ChinaPlanetLogistics($this->db);
        $fields += array('ref'=>'AUTO', 'container_type'=>'40HQ', 'nb_containers'=>1, 'fk_statut'=>0, 'customer_visible'=>1);
        foreach ($fields as $key => $value) $shipment->$key = $value;

        if (!$this->db->begin()) throw new RestException(500, 'Could not start shipment creation');
        try {
            $sql = 'SELECT rowid FROM '.MAIN_DB_PREFIX.'societe WHERE rowid='.$shipment->fk_soc.' AND entity='.$entity.' AND status=1 AND client IN (1,3) FOR UPDATE';
            $customer = $this->db->query($sql);
            if (!$customer) throw new RestException(500, 'Could not verify customer');
            if (!$this->db->fetch_object($customer)) throw new RestException(400, 'Invalid shipment customer');
            if (!empty($shipment->fk_project)) {
                $sql = 'SELECT rowid FROM '.MAIN_DB_PREFIX.'projet WHERE rowid='.$shipment->fk_project.' AND entity='.$entity.' AND fk_soc='.$shipment->fk_soc.' FOR UPDATE';
                $project = $this->db->query($sql);
                if (!$project) throw new RestException(500, 'Could not verify project');
                if (!$this->db->fetch_object($project)) throw new RestException(400, 'Invalid project for shipment customer');
            }
            $id = $shipment->create($user);
            if ($id <= 0) throw new RestException(500, 'Shipment creation failed');
            $saved = $this->savedShipment($id);
            if (!$this->db->commit()) throw new RestException(500, 'Could not commit shipment creation');
        } catch (Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
        return $this->shipmentDetails($saved);
    }

    private function shipmentEntity()
    {
        global $conf;
        $entity = (int) ($conf->entity ?? 0);
        if ($entity <= 0) throw new RestException(500, 'Active entity is unavailable');
        return $entity;
    }

    private function savedShipment($id)
    {
        $saved = new ChinaPlanetLogistics($this->db);
        if ($saved->fetch((int) $id) <= 0) throw new RestException(500, 'Could not reload shipment');
        return $saved;
    }

    // As in card.php, a mail warning never turns an already committed write into a failed request.
    private function shipmentStatusEmail($shipment, $user)
    {
        try {
            if (empty($user->admin) && getDolGlobalString('MAIN_USE_ADVANCED_PERMS') && !$user->hasRight('expedition', 'shipping_advance', 'send')) return 'permission_denied';
            if (empty($shipment->audit_customer_visible)) return 'not_public';
            $change = $shipment->last_status_change;
            if (!$change) return 'unchanged';
            require_once DOL_DOCUMENT_ROOT.'/custom/chinaplanetlogistics/class/ShipmentStatusEmailService.class.php';
            $service = new ShipmentStatusEmailService($this->db);
            $result = $service->send($shipment, $change['from'], $change['to'], $shipment->audit_reason_public, $user);
            return !empty($result['history_recorded']) ? 'sent' : 'sent_without_history';
        } catch (Throwable $e) {
            dol_syslog('Shipment status email failed for shipment '.(int) $shipment->id, LOG_ERR);
            return 'failed';
        }
    }

    private function shipmentFields($data, $creating)
    {
        if ($data === null || $data === array()) {
            $data = json_decode(file_get_contents('php://input'), true);
        }
        if (!is_array($data) || !$data) throw new RestException(400, 'A JSON object with shipment fields is required');

        $aliases = array('status'=>'fk_statut', 'origin_port'=>'port_loading', 'destination_port'=>'port_destination');
        $limits = array(
            'manual_ref'=>100, 'container_no'=>50, 'container_type'=>20, 'booking_no'=>50, 'bl_no'=>50,
            'shipping_line'=>100, 'vessel_name'=>100, 'voyage_no'=>50, 'port_loading'=>100,
            'port_destination'=>100, 'notes'=>65535, 'customer_note'=>65535, 'audit_reason_public'=>1000,
        );
        $ranges = array('nb_containers'=>array(1,9999), 'freetime_days'=>array(0,2147483647),
            'customer_visible'=>array(0,1), 'audit_customer_visible'=>array(0,1));
        if ($creating) {
            $limits['ref'] = 30;
            $ranges['fk_soc'] = array(1,2147483647);
            $ranges['fk_project'] = array(0,2147483647);
        } else {
            $ranges['send_status_email'] = array(0,1);
        }

        $fields = array();
        foreach ($data as $key => $value) {
            $field = $aliases[$key] ?? $key;
            if (array_key_exists($field, $fields)) throw new RestException(400, 'Conflicting shipment field aliases');
            if ($field === 'fk_statut') {
                $value = $this->shipmentInteger($value, 'status', 0, 2147483647);
                // cpl_status_milestone() falls back to inquiry for unknown codes.
                if (!in_array($value, array(0,1,8,9,2,3,4,5,6,7), true)) throw new RestException(400, 'Invalid status');
            } elseif (isset($ranges[$field])) {
                $value = $this->shipmentInteger($value, $field, $ranges[$field][0], $ranges[$field][1]);
            } elseif (in_array($field, array('date_etd','date_atd','date_eta','date_ata'), true)) {
                $value = $this->shipmentDate($value, $field);
            } elseif ($field === 'audit_source_type') {
                if (!is_string($value) || !isset(cpl_public_source_types()[$value])) throw new RestException(400, 'Invalid audit_source_type');
            } elseif (isset($limits[$field])) {
                if (!is_string($value) || strpos($value, "\0") !== false || strip_tags($value) !== $value) {
                    throw new RestException(400, 'Plain text required for '.$field);
                }
                $value = trim($value);
                if (mb_strlen($value, 'UTF-8') > $limits[$field] || strlen($value) > 65535) throw new RestException(400, 'Value too long for '.$field);
                if ($field === 'ref' && ($value === '' || $value === '0')) throw new RestException(400, 'Invalid ref');
            } else {
                throw new RestException(400, 'Unsupported or read-only shipment field');
            }
            $fields[$field] = $value;
        }
        if (!array_diff_key($fields, array_flip(array('audit_source_type','audit_reason_public','audit_customer_visible','send_status_email')))) {
            throw new RestException(400, 'No shipment fields provided');
        }
        return $fields + array('audit_source_type'=>'manual_team', 'audit_customer_visible'=>1);
    }

    private function shipmentInteger($value, $field, $min, $max)
    {
        if ((!is_int($value) && !(is_string($value) && preg_match('/^(?:0|[1-9][0-9]*)$/D', $value)))
            || $value < $min || $value > $max) {
            throw new RestException(400, 'Invalid '.$field);
        }
        return (int) $value;
    }

    private function shipmentDate($value, $field)
    {
        if ($value === '') return null;
        if (is_string($value) && preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $value, $parts)) {
            if ((int) $parts[1] < 1970 || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) throw new RestException(400, 'Invalid '.$field);
            $value = dol_mktime(0, 0, 0, (int) $parts[2], (int) $parts[3], (int) $parts[1]);
        }
        return $this->shipmentInteger($value, $field, 1, 253402300799);
    }

    /**
     * Upload and attach a document directly to a logistics shipment.
     * Stored in the shipment documents directory: /documents/chinaplanetlogistics/ship-{$id}/
     *
     * @param string $id                  Shipment rowid or reference
     * @param string $filename            Target file name
     * @param string $filecontent         Base64 encoded file content
     * @param string $fileencoding        Encoding (must be 'base64')
     * @param string $ref                 Optional reference fallback if id is not passed in URL
     * @param int    $publish_to_customer Whether to publish the document to the customer portal (default 0)
     * @param int    $overwrite           Overwrite existing file with same name (default 1)
     * @return array Upload result
     *
     * @url POST shipments/{id}/documents
     * @url POST upload
     */
    public function uploadDocument($id = '', $filename = '', $filecontent = '', $fileencoding = 'base64', $ref = '', $publish_to_customer = 0, $overwrite = 1)
    {
        $user = DolibarrApiAccess::$user;
        if (!$user || !empty($user->socid) || (!$user->hasRight('chinaplanetlogistics', 'write') && empty($user->admin))) {
            throw new RestException(403, 'Permission denied: write access required to upload shipment documents');
        }

        // Parse JSON body for parameters that Restler may not have bound from php://input
        $rawInput = file_get_contents('php://input');
        $body = !empty($rawInput) ? json_decode($rawInput, true) : null;
        if (is_array($body)) {
            if (empty($id) && !empty($body['id'])) $id = (string) $body['id'];
            if (empty($ref) && !empty($body['ref'])) $ref = (string) $body['ref'];
            if (empty($filename) && !empty($body['filename'])) $filename = (string) $body['filename'];
            if (empty($filecontent) && !empty($body['filecontent'])) $filecontent = (string) $body['filecontent'];
            if (isset($body['publish_to_customer'])) $publish_to_customer = !empty($body['publish_to_customer']) ? 1 : 0;
            if (isset($body['overwrite'])) $overwrite = !empty($body['overwrite']) ? 1 : 0;
        }

        $target = !empty($id) ? $id : $ref;
        if (empty($target)) {
            throw new RestException(400, 'Shipment reference or ID is required');
        }

        if (empty($filename)) {
            throw new RestException(400, 'Filename is required');
        }

        if (empty($filecontent)) {
            throw new RestException(400, 'File content is required');
        }

        // Fetch shipment
        $shipment = new ChinaPlanetLogistics($this->db);
        $fetchRes = is_numeric($target) ? $shipment->fetch((int) $target) : $shipment->fetch(0, $target);
        if ($fetchRes <= 0 || empty($shipment->id)) {
            throw new RestException(404, "Shipment '".$target."' was not found");
        }

        // Validate safe filename & extension policy
        $safeName = cpcc_portal_validate_shipment_filename($filename);
        if ($safeName === '') {
            throw new RestException(400, "Invalid filename or unsupported extension: '".$filename."'");
        }

        // Decode base64
        $content = base64_decode($filecontent, true);
        if ($content === false || strlen($content) === 0) {
            throw new RestException(400, 'Invalid base64 file content');
        }

        $actualSize = strlen($content);
        if ($actualSize > self::MAX_UPLOAD_BYTES) {
            throw new RestException(413, 'File size exceeds maximum staff allowance (200 MB)');
        }

        $extension = strtolower(pathinfo($safeName, PATHINFO_EXTENSION));
        $policy = cpcc_portal_shipment_file_policy();
        $mime = strtolower((string) (new finfo(FILEINFO_MIME_TYPE))->buffer($content));
        $allowedMimes = isset($policy[$extension]) ? array_map('strtolower', $policy[$extension]) : array();
        if ($mime === '' || !in_array($mime, $allowedMimes, true)) {
            throw new RestException(400, 'File content does not match its type');
        }

        // Target storage directory: DOL_DATA_ROOT/chinaplanetlogistics/ship-{$id}
        $moduleRoot = DOL_DATA_ROOT.'/chinaplanetlogistics';
        if (!is_dir($moduleRoot) && !dol_mkdir($moduleRoot)) {
            throw new RestException(500, 'Could not create logistics document root');
        }

        $uploadDir = cpcc_portal_shipment_doc_root($shipment->id);
        if (!is_dir($uploadDir) && !dol_mkdir($uploadDir)) {
            throw new RestException(500, 'Could not create shipment document directory');
        }

        if (!cpcc_portal_path_is_within($uploadDir, $moduleRoot)) {
            throw new RestException(400, 'Storage path rejected');
        }

        // Stored name pattern: SHIP-{$id}-{$safeName} matching manual staff upload
        $shipmentPrefix = 'SHIP-'.$shipment->id;
        $storedName = $shipmentPrefix.'-'.$safeName;

        if (empty($overwrite)) {
            $pathinfo = pathinfo($safeName);
            $baseName = !empty($pathinfo['filename']) ? $pathinfo['filename'] : $safeName;
            $ext = !empty($pathinfo['extension']) ? '.'.$pathinfo['extension'] : '';
            $counter = 2;
            while (file_exists($uploadDir.'/'.$storedName)) {
                $storedName = $shipmentPrefix.'-'.$baseName.'-'.$counter.$ext;
                $counter++;
            }
        }

        $destination = $uploadDir.'/'.$storedName;
        $written = file_put_contents($destination, $content);
        if ($written === false || $written !== $actualSize) {
            throw new RestException(500, 'Failed to write file to disk');
        }
        @chmod($destination, 0640);

        // Optional publication to customer gallery/documents portal
        $published = false;
        $publicationId = 0;
        if (!empty($publish_to_customer)) {
            $relativePath = basename($uploadDir).'/'.$storedName;
            $pubRes = cpcc_portal_gallery_publish($this->db, $shipment, $user, $relativePath, 'staff');
            if (!empty($pubRes['ok'])) {
                $published = true;
                $publicationId = (int) ($pubRes['id'] ?? 0);
            } else {
                throw new RestException(500, 'File saved but customer publication failed');
            }
        }

        return array(
            'success' => true,
            'shipment_id' => (string) $shipment->id,
            'shipment_ref' => (string) $shipment->ref,
            'filename' => $storedName,
            'original_filename' => $safeName,
            'size' => $actualSize,
            'customer_visible' => $published,
            'publication_id' => $publicationId > 0 ? $publicationId : null,
        );
    }
}
