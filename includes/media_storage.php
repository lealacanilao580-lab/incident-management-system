<?php
/**
 * Stores incident photos / videos in the database instead of on disk.
 *
 * Render's disk is wiped on every redeploy or restart, so files saved in
 * /uploads/incidents/ disappear. The database (TiDB) is permanent.
 *
 * Files are split into 512 KB chunks so no single row is large
 * (TiDB limits the size of one row).
 *
 * The incidents.media_path column keeps the same value as before
 * ("uploads/incidents/<random>.<ext>"), so nothing else has to change.
 */

const MEDIA_CHUNK_SIZE = 524288; // 512 KB

function media_ensure_tables(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS incident_media (
            file_name  VARCHAR(80) NOT NULL PRIMARY KEY,
            mime_type  VARCHAR(100) NOT NULL,
            size_bytes INT NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) DEFAULT CHARSET=utf8mb4"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS incident_media_chunks (
            file_name VARCHAR(80) NOT NULL,
            seq       INT NOT NULL,
            data      MEDIUMBLOB NOT NULL,
            PRIMARY KEY (file_name, seq)
        ) DEFAULT CHARSET=utf8mb4"
    );

    $done = true;
}

/**
 * Save an uploaded temp file into the database.
 *
 * @throws RuntimeException when the file cannot be read or saved
 */
function media_store_upload(PDO $pdo, string $tmpPath, string $fileName, string $mimeType): void
{
    media_ensure_tables($pdo);

    $size = filesize($tmpPath);
    $fh = fopen($tmpPath, 'rb');
    if ($fh === false || $size === false || $size <= 0) {
        throw new RuntimeException('Cannot read the uploaded file.');
    }

    // Do not disturb a transaction the caller may already have open.
    $ownTransaction = !$pdo->inTransaction();
    if ($ownTransaction) {
        $pdo->beginTransaction();
    }

    try {
        $pdo->prepare('INSERT INTO incident_media (file_name, mime_type, size_bytes) VALUES (?, ?, ?)')
            ->execute([$fileName, $mimeType, (int)$size]);

        // UNHEX(?) lets binary data travel safely as plain hex text.
        $insert = $pdo->prepare('INSERT INTO incident_media_chunks (file_name, seq, data) VALUES (?, ?, UNHEX(?))');

        $seq = 0;
        while (!feof($fh)) {
            $chunk = fread($fh, MEDIA_CHUNK_SIZE);
            if ($chunk === false) {
                throw new RuntimeException('Read error while saving the file.');
            }
            if ($chunk === '') {
                break;
            }
            $insert->execute([$fileName, $seq++, bin2hex($chunk)]);
        }

        if ($ownTransaction) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($ownTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    } finally {
        fclose($fh);
    }
}

/** Remove a stored file (used if the report could not be saved). */
function media_delete(PDO $pdo, string $fileName): void
{
    try {
        media_ensure_tables($pdo);
        $pdo->prepare('DELETE FROM incident_media_chunks WHERE file_name = ?')->execute([$fileName]);
        $pdo->prepare('DELETE FROM incident_media WHERE file_name = ?')->execute([$fileName]);
    } catch (Throwable $e) {
        error_log('Media cleanup failed: ' . $e->getMessage());
    }
}

/**
 * Send a stored file to the browser (supports Range requests so videos can seek).
 * Falls back to the old on-disk copy for files uploaded before this change.
 * Returns false when the file does not exist anywhere.
 */
function media_serve(PDO $pdo, string $fileName): bool
{
    media_ensure_tables($pdo);

    $stmt = $pdo->prepare('SELECT mime_type, size_bytes FROM incident_media WHERE file_name = ? LIMIT 1');
    $stmt->execute([$fileName]);
    $meta = $stmt->fetch(PDO::FETCH_ASSOC);

    // Old files that still exist on disk (uploaded before the move to the database).
    if (!$meta) {
        $diskPath = __DIR__ . '/../uploads/incidents/' . $fileName;
        if (!is_file($diskPath)) {
            return false;
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($diskPath) ?: 'application/octet-stream';
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($diskPath));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=86400');
        readfile($diskPath);
        return true;
    }

    $total = (int)$meta['size_bytes'];
    $start = 0;
    $end   = $total - 1;

    if (!empty($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $m)) {
        if ($m[1] !== '') {
            $start = (int)$m[1];
            if ($m[2] !== '') {
                $end = min((int)$m[2], $total - 1);
            }
        } elseif ($m[2] !== '') {
            $start = max(0, $total - (int)$m[2]);
        }

        if ($start > $end || $start >= $total) {
            http_response_code(416);
            header('Content-Range: bytes */' . $total);
            return true;
        }
        http_response_code(206);
        header("Content-Range: bytes {$start}-{$end}/{$total}");
    }

    header('Content-Type: ' . $meta['mime_type']);
    header('Content-Length: ' . ($end - $start + 1));
    header('Accept-Ranges: bytes');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=86400');

    // Release the session lock so one big video does not block other page loads.
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    $firstSeq = intdiv($start, MEDIA_CHUNK_SIZE);
    $lastSeq  = intdiv($end, MEDIA_CHUNK_SIZE);

    $read = $pdo->prepare('SELECT data FROM incident_media_chunks WHERE file_name = ? AND seq = ? LIMIT 1');

    for ($seq = $firstSeq; $seq <= $lastSeq; $seq++) {
        $read->execute([$fileName, $seq]);
        $data = $read->fetchColumn();
        if ($data === false) {
            break;
        }

        $chunkStart = $seq * MEDIA_CHUNK_SIZE;
        $from = max(0, $start - $chunkStart);
        $to   = min(strlen($data) - 1, $end - $chunkStart);
        echo substr($data, $from, $to - $from + 1);
        flush();
    }

    return true;
}
