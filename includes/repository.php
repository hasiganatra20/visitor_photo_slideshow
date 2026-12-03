<?php
/**
 * MySQL PDO repository managing visitors, visits, photos, consent logs, and real-time TV events.
 */

declare(strict_types=1);

class SlideRepository
{
    private PDO $pdo;
    private array $config;

    public function __construct(PDO $pdo, array $config)
    {
        $this->pdo = $pdo;
        $this->config = $config;
    }

    public function getRuntimeSettings(): array
    {
        $stmt = $this->pdo->query('SELECT setting_key, setting_value FROM app_settings');
        $raw = [];
        foreach ($stmt->fetchAll() as $row) {
            $raw[$row['setting_key']] = $row['setting_value'];
        }
        return [
            'slide_duration_seconds' => (int)($raw['slide_duration_seconds'] ?? $this->config['slide_duration_seconds']),
            'auto_approve' => strtolower((string)($raw['auto_approve'] ?? ($this->config['auto_approve'] ? 'true' : 'false'))) === 'true',
            'slideshow_paused' => strtolower((string)($raw['slideshow_paused'] ?? 'false')) === 'true',
        ];
    }

    public function updateRuntimeSettings(?int $durationSeconds, ?bool $autoApprove, ?bool $paused): array
    {
        $now = utc_now_mysql();
        $updates = [];
        if ($durationSeconds !== null) {
            $updates['slide_duration_seconds'] = (string)max(3, min(60, $durationSeconds));
        }
        if ($autoApprove !== null) {
            $updates['auto_approve'] = $autoApprove ? 'true' : 'false';
        }
        if ($paused !== null) {
            $updates['slideshow_paused'] = $paused ? 'true' : 'false';
        }

        if (!empty($updates)) {
            $stmt = $this->pdo->prepare(
                'INSERT INTO app_settings (setting_key, setting_value, updated_at)
                 VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = VALUES(updated_at)'
            );
            foreach ($updates as $k => $v) {
                $stmt->execute([$k, $v, $now]);
            }
        }

        $settings = $this->getRuntimeSettings();
        $this->emitEvent('settings', $settings);
        return $settings;
    }

    public function emitEvent(string $type, array $payload): void
    {
        $encoded = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($encoded === false) {
            $encoded = '{}';
        }
        $stmt = $this->pdo->prepare(
            'INSERT INTO slideshow_events (event_type, payload_json, created_at) VALUES (?, ?, ?)'
        );
        $stmt->execute([
            $type,
            $encoded,
            utc_now_mysql(),
        ]);
    }

    public function getLatestEventId(): int
    {
        $row = $this->pdo->query('SELECT COALESCE(MAX(id), 0) AS max_id FROM slideshow_events')->fetch();
        return (int)($row['max_id'] ?? 0);
    }

    public function getEventsSince(int $lastEventId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, event_type, payload_json, created_at
             FROM slideshow_events
             WHERE id > ?
             ORDER BY id ASC
             LIMIT 50'
        );
        $stmt->execute([$lastEventId]);
        $events = [];
        foreach ($stmt->fetchAll() as $row) {
            $events[] = [
                'id' => (int)$row['id'],
                'type' => $row['event_type'],
                'payload' => json_decode((string)$row['payload_json'], true) ?? [],
            ];
        }
        return $events;
    }

    public function lookupVisitor(?string $email, ?string $visitorCode, ?string $visitorToken): ?array
    {
        $row = null;
        if ($visitorToken !== null && trim($visitorToken) !== '') {
            $stmt = $this->pdo->prepare('SELECT * FROM visitors WHERE visitor_token = ? LIMIT 1');
            $stmt->execute([trim($visitorToken)]);
            $row = $stmt->fetch() ?: null;
        }
        if ($row === null && $visitorCode !== null && trim($visitorCode) !== '') {
            $stmt = $this->pdo->prepare('SELECT * FROM visitors WHERE UPPER(visitor_code) = UPPER(?) LIMIT 1');
            $stmt->execute([trim($visitorCode)]);
            $row = $stmt->fetch() ?: null;
        }
        if ($row === null && $email !== null && trim($email) !== '') {
            $emailHash = hash_secret_value(strtolower(trim($email)), $this->config['app_secret']);
            $stmt = $this->pdo->prepare('SELECT * FROM visitors WHERE email_hash = ? LIMIT 1');
            $stmt->execute([$emailHash]);
            $row = $stmt->fetch() ?: null;
        }

        if ($row === null) {
            return null;
        }

        $now = utc_now_mysql();
        $countStmt = $this->pdo->prepare(
            "SELECT COUNT(*) AS cnt FROM photos
             WHERE visitor_id = ? AND status = 'approved' AND expires_at > ?"
        );
        $countStmt->execute([$row['id'], $now]);
        $cntRow = $countStmt->fetch();

        return [
            'visitor_id' => $row['id'],
            'display_name' => $row['display_name'],
            'email_hint' => $row['email_hint'],
            'visitor_code' => $row['visitor_code'],
            'visit_count' => (int)$row['visit_count'],
            'previous_photo_count' => (int)($cntRow['cnt'] ?? 0),
            'is_returning' => true,
        ];
    }

    public function recordVisitAndPhotos(
        string $displayName,
        string $normalizedEmail,
        ?string $visitorToken,
        ?string $visitorCode,
        array $savedFiles,
        string $clientIp,
        string $userAgent
    ): array {
        $now = utc_now_mysql();
        $expiresAt = utc_now_mysql($this->config['photo_retention_days'] * 86400);
        $emailHash = hash_secret_value($normalizedEmail, $this->config['app_secret']);
        $emailHint = mask_email($normalizedEmail);
        $ipHash = hash_secret_value($clientIp, $this->config['app_secret']);
        $runtime = $this->getRuntimeSettings();
        $initialStatus = $runtime['auto_approve'] ? 'approved' : 'pending';

        $this->pdo->beginTransaction();
        try {
            $existing = null;
            if ($visitorToken !== null && trim($visitorToken) !== '') {
                $stmt = $this->pdo->prepare('SELECT * FROM visitors WHERE visitor_token = ? FOR UPDATE');
                $stmt->execute([trim($visitorToken)]);
                $existing = $stmt->fetch() ?: null;
            }
            if ($existing === null && $visitorCode !== null && trim($visitorCode) !== '') {
                $stmt = $this->pdo->prepare('SELECT * FROM visitors WHERE UPPER(visitor_code) = UPPER(?) FOR UPDATE');
                $stmt->execute([trim($visitorCode)]);
                $existing = $stmt->fetch() ?: null;
            }
            if ($existing === null) {
                $stmt = $this->pdo->prepare('SELECT * FROM visitors WHERE email_hash = ? FOR UPDATE');
                $stmt->execute([$emailHash]);
                $existing = $stmt->fetch() ?: null;
            }

            if ($existing !== null) {
                $visitorId = $existing['id'];
                $visitNumber = (int)$existing['visit_count'] + 1;
                $isReturning = true;
                $activeToken = $existing['visitor_token'];
                $activeCode = $existing['visitor_code'];

                $upd = $this->pdo->prepare(
                    'UPDATE visitors SET display_name = ?, visit_count = ?, last_visit_at = ? WHERE id = ?'
                );
                $upd->execute([$displayName, $visitNumber, $now, $visitorId]);
            } else {
                $visitorId = generate_uuid_v4();
                $visitNumber = 1;
                $isReturning = false;
                $activeToken = generate_visitor_token();
                $activeCode = generate_visitor_code();

                $checkCode = $this->pdo->prepare('SELECT 1 FROM visitors WHERE visitor_code = ?');
                while (true) {
                    $checkCode->execute([$activeCode]);
                    if (!$checkCode->fetch()) {
                        break;
                    }
                    $activeCode = generate_visitor_code();
                }

                $ins = $this->pdo->prepare(
                    'INSERT INTO visitors (
                        id, display_name, email_hash, email_hint, visitor_code,
                        visitor_token, visit_count, created_at, last_visit_at
                     ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $ins->execute([
                    $visitorId,
                    $displayName,
                    $emailHash,
                    $emailHint,
                    $activeCode,
                    $activeToken,
                    $visitNumber,
                    $now,
                    $now,
                ]);
            }

            $visitId = generate_uuid_v4();
            $this->pdo->prepare(
                'INSERT INTO visits (id, visitor_id, visit_number, created_at) VALUES (?, ?, ?, ?)'
            )->execute([$visitId, $visitorId, $visitNumber, $now]);

            // Audit explicit consent grant
            $this->pdo->prepare(
                "INSERT INTO consent_logs (id, visitor_id, consent_version, action, ip_hash, user_agent, created_at)
                 VALUES (?, ?, ?, 'granted', ?, ?, ?)"
            )->execute([
                generate_uuid_v4(),
                $visitorId,
                $this->config['consent_version'],
                $ipHash,
                substr($userAgent, 0, 200),
                $now,
            ]);

            // Fetch previous approved photos BEFORE inserting current batch
            $previousSlides = [];
            if ($isReturning) {
                $limit = (int)$this->config['returning_history_limit'];
                $prevStmt = $this->pdo->prepare(
                    "SELECT p.id, p.visitor_id, p.stored_filename, p.width, p.height,
                            p.created_at, vt.visit_number
                     FROM photos p
                     JOIN visits vt ON vt.id = p.visit_id
                     WHERE p.visitor_id = ? AND p.status = 'approved' AND p.expires_at > ?
                     ORDER BY p.created_at DESC
                     LIMIT $limit"
                );
                $prevStmt->execute([$visitorId, $now]);
                foreach ($prevStmt->fetchAll() as $row) {
                    $previousSlides[] = [
                        'photo_id' => $row['id'],
                        'visitor_id' => $row['visitor_id'],
                        'display_name' => $displayName,
                        'visit_number' => (int)$row['visit_number'],
                        'is_returning_visitor' => true,
                        'is_memory' => true,
                        'is_new' => false,
                        'photo_url' => 'api/photo.php?file=' . rawurlencode($row['stored_filename']),
                        'width' => (int)$row['width'],
                        'height' => (int)$row['height'],
                        'uploaded_at' => $row['created_at'],
                    ];
                }
            }

            $uploadedSlides = [];
            $photoIns = $this->pdo->prepare(
                'INSERT INTO photos (
                    id, visitor_id, visit_id, stored_filename, original_filename,
                    mime_type, size_bytes, width, height, status, play_count,
                    expires_at, created_at
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?)'
            );

            foreach ($savedFiles as $file) {
                $photoId = generate_uuid_v4();
                $photoIns->execute([
                    $photoId,
                    $visitorId,
                    $visitId,
                    $file['stored_filename'],
                    $file['original_filename'],
                    $file['mime_type'],
                    $file['size_bytes'],
                    $file['width'],
                    $file['height'],
                    $initialStatus,
                    $expiresAt,
                    $now,
                ]);
                $uploadedSlides[] = [
                    'photo_id' => $photoId,
                    'visitor_id' => $visitorId,
                    'display_name' => $displayName,
                    'visit_number' => $visitNumber,
                    'is_returning_visitor' => $isReturning,
                    'is_memory' => false,
                    'is_new' => true,
                    'photo_url' => 'api/photo.php?file=' . rawurlencode($file['stored_filename']),
                    'width' => $file['width'],
                    'height' => $file['height'],
                    'uploaded_at' => $now,
                ];
            }

            if ($initialStatus === 'approved') {
                $combined = array_merge(interleave_slides_by_visitor($uploadedSlides), $previousSlides);
                $this->emitEvent('enqueue', [
                    'slides' => $combined,
                    'interrupt_ambient' => true,
                ]);
            }

            $this->pdo->commit();

            return [
                'visitor_id' => $visitorId,
                'display_name' => $displayName,
                'visitor_code' => $activeCode,
                'visitor_token' => $activeToken,
                'email_hint' => $emailHint,
                'visit_number' => $visitNumber,
                'is_returning' => $isReturning,
                'uploaded_photos' => $uploadedSlides,
                'previous_photos_queued' => $previousSlides,
                'moderation_status' => $initialStatus,
                'slide_duration_seconds' => $runtime['slide_duration_seconds'],
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function getActiveSlides(): array
    {
        $now = utc_now_mysql();
        $stmt = $this->pdo->prepare(
            "SELECT p.id, p.visitor_id, v.display_name, v.visit_count,
                    vt.visit_number, p.stored_filename, p.width, p.height, p.created_at
             FROM photos p
             JOIN visitors v ON v.id = p.visitor_id
             JOIN visits vt ON vt.id = p.visit_id
             WHERE p.status = 'approved' AND p.expires_at > ?
             ORDER BY p.created_at DESC"
        );
        $stmt->execute([$now]);

        $slides = [];
        foreach ($stmt->fetchAll() as $row) {
            $slides[] = [
                'photo_id' => $row['id'],
                'visitor_id' => $row['visitor_id'],
                'display_name' => $row['display_name'],
                'visit_number' => (int)$row['visit_number'],
                'is_returning_visitor' => (int)$row['visit_count'] > 1,
                'is_memory' => (int)$row['visit_number'] < (int)$row['visit_count'],
                'is_new' => false,
                'photo_url' => 'api/photo.php?file=' . rawurlencode($row['stored_filename']),
                'width' => (int)$row['width'],
                'height' => (int)$row['height'],
                'uploaded_at' => $row['created_at'],
            ];
        }
        return interleave_slides_by_visitor($slides);
    }

    public function incrementPlayCount(string $photoId): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE photos
             SET play_count = play_count + 1, last_played_at = ?
             WHERE id = ? AND status = 'approved'"
        );
        $stmt->execute([utc_now_mysql(), $photoId]);
    }

    public function getVisitorPortal(?string $visitorToken, ?string $email, ?string $visitorCode): ?array
    {
        $visitor = null;
        if ($visitorToken !== null && trim($visitorToken) !== '') {
            $stmt = $this->pdo->prepare('SELECT * FROM visitors WHERE visitor_token = ? LIMIT 1');
            $stmt->execute([trim($visitorToken)]);
            $visitor = $stmt->fetch() ?: null;
        } elseif ($email !== null && trim($email) !== '' && $visitorCode !== null && trim($visitorCode) !== '') {
            $emailHash = hash_secret_value(strtolower(trim($email)), $this->config['app_secret']);
            $stmt = $this->pdo->prepare(
                'SELECT * FROM visitors WHERE email_hash = ? AND UPPER(visitor_code) = UPPER(?) LIMIT 1'
            );
            $stmt->execute([$emailHash, trim($visitorCode)]);
            $visitor = $stmt->fetch() ?: null;
        }

        if ($visitor === null) {
            return null;
        }

        $pStmt = $this->pdo->prepare(
            "SELECT p.*, vt.visit_number
             FROM photos p
             JOIN visits vt ON vt.id = p.visit_id
             WHERE p.visitor_id = ? AND p.status != 'deleted'
             ORDER BY p.created_at DESC"
        );
        $pStmt->execute([$visitor['id']]);

        $photos = [];
        foreach ($pStmt->fetchAll() as $row) {
            $photos[] = [
                'photo_id' => $row['id'],
                'original_filename' => $row['original_filename'],
                'photo_url' => 'api/photo.php?file=' . rawurlencode($row['stored_filename']),
                'mime_type' => $row['mime_type'],
                'size_bytes' => (int)$row['size_bytes'],
                'width' => (int)$row['width'],
                'height' => (int)$row['height'],
                'status' => $row['status'],
                'visit_number' => (int)$row['visit_number'],
                'play_count' => (int)$row['play_count'],
                'created_at' => $row['created_at'],
                'expires_at' => $row['expires_at'],
            ];
        }

        return [
            'visitor_id' => $visitor['id'],
            'display_name' => $visitor['display_name'],
            'email_hint' => $visitor['email_hint'],
            'visitor_code' => $visitor['visitor_code'],
            'visitor_token' => $visitor['visitor_token'],
            'visit_count' => (int)$visitor['visit_count'],
            'photos' => $photos,
        ];
    }

    public function deleteVisitorPhoto(string $photoId, string $visitorToken): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT p.id, p.stored_filename
             FROM photos p
             JOIN visitors v ON v.id = p.visitor_id
             WHERE p.id = ? AND v.visitor_token = ? AND p.status != 'deleted'
             LIMIT 1"
        );
        $stmt->execute([$photoId, trim($visitorToken)]);
        $row = $stmt->fetch();
        if (!$row) {
            return false;
        }

        $this->pdo->prepare("UPDATE photos SET status = 'deleted' WHERE id = ?")->execute([$photoId]);
        $this->removeFileQuietly($row['stored_filename']);
        $this->emitEvent('remove', ['photo_ids' => [$photoId]]);
        return true;
    }

    public function revokeVisitorConsent(string $visitorToken, string $clientIp, string $userAgent): array
    {
        $stmt = $this->pdo->prepare('SELECT id FROM visitors WHERE visitor_token = ? LIMIT 1');
        $stmt->execute([trim($visitorToken)]);
        $visitor = $stmt->fetch();
        if (!$visitor) {
            throw new ValidationException('Visitor session not found.', 404);
        }
        $visitorId = $visitor['id'];

        $pStmt = $this->pdo->prepare(
            "SELECT id, stored_filename FROM photos WHERE visitor_id = ? AND status != 'deleted'"
        );
        $pStmt->execute([$visitorId]);
        $rows = $pStmt->fetchAll();

        $removedIds = array_column($rows, 'id');
        $filenames = array_column($rows, 'stored_filename');

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare("UPDATE photos SET status = 'deleted' WHERE visitor_id = ?")
                ->execute([$visitorId]);
            $this->pdo->prepare(
                "INSERT INTO consent_logs (id, visitor_id, consent_version, action, ip_hash, user_agent, created_at)
                 VALUES (?, ?, ?, 'revoked', ?, ?, ?)"
            )->execute([
                generate_uuid_v4(),
                $visitorId,
                $this->config['consent_version'],
                hash_secret_value($clientIp, $this->config['app_secret']),
                substr($userAgent, 0, 200),
                utc_now_mysql(),
            ]);
            if (!empty($removedIds)) {
                $this->emitEvent('remove', ['photo_ids' => $removedIds]);
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        foreach ($filenames as $fname) {
            $this->removeFileQuietly((string)$fname);
        }
        return $removedIds;
    }

    public function adminListPhotos(): array
    {
        $rows = $this->pdo->query(
            "SELECT p.id, p.visitor_id, v.display_name, v.email_hint, v.visit_count,
                    vt.visit_number, p.stored_filename, p.original_filename,
                    p.mime_type, p.size_bytes, p.width, p.height, p.status,
                    p.play_count, p.created_at, p.expires_at
             FROM photos p
             JOIN visitors v ON v.id = p.visitor_id
             JOIN visits vt ON vt.id = p.visit_id
             WHERE p.status != 'deleted'
             ORDER BY p.created_at DESC"
        )->fetchAll();

        return array_map(static function (array $r): array {
            return [
                'photo_id' => $r['id'],
                'visitor_id' => $r['visitor_id'],
                'display_name' => $r['display_name'],
                'email_hint' => $r['email_hint'],
                'visit_count' => (int)$r['visit_count'],
                'visit_number' => (int)$r['visit_number'],
                'photo_url' => 'api/photo.php?file=' . rawurlencode($r['stored_filename']),
                'original_filename' => $r['original_filename'],
                'mime_type' => $r['mime_type'],
                'size_bytes' => (int)$r['size_bytes'],
                'width' => (int)$r['width'],
                'height' => (int)$r['height'],
                'status' => $r['status'],
                'play_count' => (int)$r['play_count'],
                'created_at' => $r['created_at'],
                'expires_at' => $r['expires_at'],
            ];
        }, $rows);
    }

    public function adminSetPhotoStatus(string $photoId, string $newStatus): void
    {
        if (!in_array($newStatus, ['approved', 'hidden', 'deleted'], true)) {
            throw new ValidationException('Invalid status.', 400);
        }

        $stmt = $this->pdo->prepare(
            'SELECT p.*, v.display_name, v.visit_count, vt.visit_number
             FROM photos p
             JOIN visitors v ON v.id = p.visitor_id
             JOIN visits vt ON vt.id = p.visit_id
             WHERE p.id = ? LIMIT 1'
        );
        $stmt->execute([$photoId]);
        $row = $stmt->fetch();
        if (!$row) {
            throw new ValidationException('Photo not found.', 404);
        }

        $this->pdo->prepare('UPDATE photos SET status = ? WHERE id = ?')->execute([$newStatus, $photoId]);

        if ($newStatus === 'deleted') {
            $this->removeFileQuietly($row['stored_filename']);
        }

        if ($newStatus === 'approved') {
            $this->emitEvent('enqueue', [
                'slides' => [[
                    'photo_id' => $row['id'],
                    'visitor_id' => $row['visitor_id'],
                    'display_name' => $row['display_name'],
                    'visit_number' => (int)$row['visit_number'],
                    'is_returning_visitor' => (int)$row['visit_count'] > 1,
                    'is_memory' => (int)$row['visit_number'] < (int)$row['visit_count'],
                    'is_new' => false,
                    'photo_url' => 'api/photo.php?file=' . rawurlencode($row['stored_filename']),
                    'width' => (int)$row['width'],
                    'height' => (int)$row['height'],
                    'uploaded_at' => $row['created_at'],
                ]],
                'interrupt_ambient' => true,
            ]);
        } else {
            $this->emitEvent('remove', ['photo_ids' => [$photoId]]);
        }
    }

    public function cleanupExpiredPhotos(): void
    {
        $now = utc_now_mysql();
        $stmt = $this->pdo->prepare(
            "SELECT id, stored_filename FROM photos WHERE expires_at <= ? AND status != 'deleted'"
        );
        $stmt->execute([$now]);
        $rows = $stmt->fetchAll();
        if (empty($rows)) {
            return;
        }
        $upd = $this->pdo->prepare(
            "UPDATE photos SET status = 'deleted' WHERE expires_at <= ? AND status != 'deleted'"
        );
        $upd->execute([$now]);
        foreach ($rows as $row) {
            $this->removeFileQuietly((string)$row['stored_filename']);
        }
    }

    private function removeFileQuietly(string $storedFilename): void
    {
        $path = $this->config['upload_dir'] . DIRECTORY_SEPARATOR . basename($storedFilename);
        if (is_file($path)) {
            @unlink($path);
        }
    }
}
