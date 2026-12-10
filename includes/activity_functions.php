
<?php

/**
 * Record an activity performed in the system.
 *
 * @param PDO $pdo
 * @param int|null $userId
 * @param string $action
 * @param string $description
 * @param string|null $entityType
 * @param int|null $entityId
 * @return bool
 */
function logActivity(
    PDO $pdo,
    ?int $userId,
    string $action,
    string $description,
    ?string $entityType = null,
    ?int $entityId = null
): bool {

    try {
        $ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;

        $stmt = $pdo->prepare("
            INSERT INTO activity_logs (
                user_id,
                action,
                description,
                entity_type,
                entity_id,
                ip_address
            )
            VALUES (?, ?, ?, ?, ?, ?)
        ");

        return $stmt->execute([
            $userId,
            $action,
            $description,
            $entityType,
            $entityId,
            $ipAddress
        ]);

    } catch (PDOException $e) {
        error_log('Activity log error: ' . $e->getMessage());
        return false;
    }
}
