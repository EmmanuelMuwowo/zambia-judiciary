<?php
// verify_database.php
require_once 'includes/config.php';

try {
    $database = new Database();
    $db = $database->getConnection();
    
    echo "<h3>Database Structure Verification</h3>";
    
    $tablesToCheck = [
        'case_notes' => ['id', 'case_id', 'note_content', 'created_by', 'is_judge_note', 'created_at'],
        'hearings' => ['id', 'case_id', 'hearing_date', 'purpose', 'location', 'notes', 'created_by', 'created_at'],
        'documents' => ['id', 'case_id', 'document_name', 'file_path', 'uploaded_by', 'uploaded_at'],
        'case_decisions' => ['id', 'case_id', 'decision_type', 'ruling_summary', 'decision_date', 'created_by']
    ];
    
    foreach ($tablesToCheck as $table => $expectedColumns) {
        $stmt = $db->query("DESCRIBE $table");
        $actualColumns = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        $missingColumns = array_diff($expectedColumns, $actualColumns);
        $extraColumns = array_diff($actualColumns, $expectedColumns);
        
        if (empty($missingColumns)) {
            echo "<p style='color: green;'>✅ $table - All columns present</p>";
        } else {
            echo "<p style='color: red;'>❌ $table - Missing columns: " . implode(', ', $missingColumns) . "</p>";
        }
        
        if (!empty($extraColumns)) {
            echo "<p style='color: orange;'>⚠️ $table - Extra columns: " . implode(', ', $extraColumns) . "</p>";
        }
    }
    
} catch (Exception $e) {
    echo "<p style='color: red;'>Error: " . $e->getMessage() . "</p>";
}
?><?php
// verify_database.php
require_once 'includes/config.php';

try {
    $database = new Database();
    $db = $database->getConnection();
    
    echo "<h3>Database Structure Verification</h3>";
    
    $tablesToCheck = [
        'case_notes' => ['id', 'case_id', 'note_content', 'created_by', 'is_judge_note', 'created_at'],
        'hearings' => ['id', 'case_id', 'hearing_date', 'purpose', 'location', 'notes', 'created_by', 'created_at'],
        'documents' => ['id', 'case_id', 'document_name', 'file_path', 'uploaded_by', 'uploaded_at'],
        'case_decisions' => ['id', 'case_id', 'decision_type', 'ruling_summary', 'decision_date', 'created_by']
    ];
    
    foreach ($tablesToCheck as $table => $expectedColumns) {
        $stmt = $db->query("DESCRIBE $table");
        $actualColumns = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        $missingColumns = array_diff($expectedColumns, $actualColumns);
        $extraColumns = array_diff($actualColumns, $expectedColumns);
        
        if (empty($missingColumns)) {
            echo "<p style='color: green;'>✅ $table - All columns present</p>";
        } else {
            echo "<p style='color: red;'>❌ $table - Missing columns: " . implode(', ', $missingColumns) . "</p>";
        }
        
        if (!empty($extraColumns)) {
            echo "<p style='color: orange;'>⚠️ $table - Extra columns: " . implode(', ', $extraColumns) . "</p>";
        }
    }
    
} catch (Exception $e) {
    echo "<p style='color: red;'>Error: " . $e->getMessage() . "</p>";
}
?>