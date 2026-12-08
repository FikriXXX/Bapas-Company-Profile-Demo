<?php
// admin/includes/audit.php
require_once __DIR__ . '/../../config/database.php';

function logAuditChange(string $tableName, int $recordId, string $fieldName, ?string $oldValue, ?string $newValue, string $actionType = 'update', ?int $userId = null): void {
    if ($oldValue === $newValue && $actionType === 'update') {
        return; // No change
    }

    if ($userId === null && isset($_SESSION['admin_user_id'])) {
        $userId = (int)$_SESSION['admin_user_id'];
    }

    try {
        $db = getDB();
        $stmt = $db->prepare("INSERT INTO audit_log (table_name, record_id, field_name, old_value, new_value, action_type, changed_by, changed_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
        $stmt->execute([
            $tableName,
            $recordId,
            $fieldName,
            $oldValue,
            $newValue,
            $actionType,
            $userId
        ]);
    } catch (Exception $e) {
        error_log("Audit log failed: " . $e->getMessage());
    }
}

function logMultiFieldAudit(string $tableName, int $recordId, array $oldData, array $newData, string $actionType = 'update', ?int $userId = null): void {
    foreach ($newData as $field => $newVal) {
        $oldVal = $oldData[$field] ?? null;
        // String conversion for comparison
        $oldStr = $oldVal !== null ? (string)$oldVal : null;
        $newStr = $newVal !== null ? (string)$newVal : null;

        if ($oldStr !== $newStr || $actionType === 'create') {
            logAuditChange($tableName, $recordId, $field, $oldStr, $newStr, $actionType, $userId);
        }
    }
}
