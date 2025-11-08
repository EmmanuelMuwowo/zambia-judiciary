<?php
// reset_database_tables.php
require_once 'includes/config.php';

try {
    $database = new Database();
    $db = $database->getConnection();
    
    echo "<h3>Resetting Database Tables</h3>";
    
    // Drop and recreate tables with correct structure
    $tables = [
        'case_notes' => "DROP TABLE IF EXISTS case_notes",
        'hearings' => "DROP TABLE IF EXISTS hearings", 
        'documents' => "DROP TABLE IF EXISTS documents",
        'case_decisions' => "DROP TABLE IF EXISTS case_decisions"
    ];
    
    foreach ($tables as $table => $dropSql) {
        $db->exec($dropSql);
        echo "<p>Dropped table: $table</p>";
    }
    
    // Recreate tables with correct structure
    $createTables = [
        'case_notes' => "
            CREATE TABLE case_notes (
                id INT AUTO_INCREMENT PRIMARY KEY,
                case_id INT NOT NULL,
                note_content TEXT NOT NULL,
                created_by INT NOT NULL,
                is_judge_note BOOLEAN DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                FOREIGN KEY (case_id) REFERENCES cases(id) ON DELETE CASCADE,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
            )
        ",
        
        'hearings' => "
            CREATE TABLE hearings (
                id INT AUTO_INCREMENT PRIMARY KEY,
                case_id INT NOT NULL,
                hearing_date DATETIME NOT NULL,
                purpose VARCHAR(255) NOT NULL,
                location VARCHAR(255) NOT NULL,
                notes TEXT,
                created_by INT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                FOREIGN KEY (case_id) REFERENCES cases(id) ON DELETE CASCADE,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
            )
        ",
        
        'documents' => "
            CREATE TABLE documents (
                id INT AUTO_INCREMENT PRIMARY KEY,
                case_id INT NOT NULL,
                document_name VARCHAR(255) NOT NULL,
                file_path VARCHAR(500) NOT NULL,
                file_type VARCHAR(100),
                file_size INT,
                description TEXT,
                uploaded_by INT NOT NULL,
                uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (case_id) REFERENCES cases(id) ON DELETE CASCADE,
                FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE CASCADE
            )
        ",
        
        'case_decisions' => "
            CREATE TABLE case_decisions (
                id INT AUTO_INCREMENT PRIMARY KEY,
                case_id INT NOT NULL,
                decision_type ENUM('granted', 'dismissed', 'partial', 'settled', 'adjourned', 'other') NOT NULL,
                ruling_summary TEXT NOT NULL,
                detailed_ruling TEXT,
                decision_date DATE NOT NULL,
                effective_date DATE,
                penalties_awarded TEXT,
                costs_awarded VARCHAR(255),
                created_by INT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                FOREIGN KEY (case_id) REFERENCES cases(id) ON DELETE CASCADE,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
            )
        "
    ];
    
    foreach ($createTables as $table => $createSql) {
        $db->exec($createSql);
        echo "<p style='color: green;'>✅ Created table: $table</p>";
    }
    
    // Create indexes
    $indexes = [
        "CREATE INDEX idx_case_notes_case_id ON case_notes(case_id)",
        "CREATE INDEX idx_hearings_case_id ON hearings(case_id)",
        "CREATE INDEX idx_hearings_date ON hearings(hearing_date)",
        "CREATE INDEX idx_documents_case_id ON documents(case_id)",
        "CREATE INDEX idx_case_decisions_case_id ON case_decisions(case_id)",
        "CREATE INDEX idx_case_decisions_decision_date ON case_decisions(decision_date)"
    ];
    
    foreach ($indexes as $indexSql) {
        $db->exec($indexSql);
        echo "<p>Created index</p>";
    }
    
    echo "<h3 style='color: green;'>✅ Database reset completed successfully!</h3>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>❌ Error: " . $e->getMessage() . "</p>";
}
?>