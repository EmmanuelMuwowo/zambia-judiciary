<?php
// test_judge_file.php
$judge_dashboard = 'judge/dashboard.php';
$judge_dasboard = 'judge/dasboard.php';

if (file_exists($judge_dashboard)) {
    echo "✅ Correct file exists: judge/dashboard.php";
} elseif (file_exists($judge_dasboard)) {
    echo "⚠️ File exists but has typo: judge/dasboard.php (should be dashboard.php)";
} else {
    echo "❌ No judge dashboard file found!";
}
?>