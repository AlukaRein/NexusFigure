<?php
/**
 * BUG REPORT DASHBOARD
 * Dashboard interaktif untuk melihat hasil testing dan bug yang ditemukan
 */

session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

include '../db.php';
$conn = get_db_connection();

// Initialize test results
$testResults = [
    'critical' => [],
    'high' => [],
    'medium' => [],
    'low' => [],
    'passed' => [],
    'warnings' => []
];

// Run all tests
include 'automated_bug_detector.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bug Report Dashboard - Nexus Figura</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 20px;
            min-height: 100vh;
        }
        .container { max-width: 1400px; margin: 0 auto; }
        .header {
            background: white;
            padding: 30px;
            border-radius: 20px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            margin-bottom: 30px;
            text-align: center;
        }
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            text-align: center;
        }
        .stat-card.critical { border-left: 5px solid #dc3545; }
        .stat-card.high { border-left: 5px solid #ff9800; }
        .stat-card.medium { border-left: 5px solid #ffc107; }
        .stat-card.low { border-left: 5px solid #17a2b8; }
        .stat-card.passed { border-left: 5px solid #28a745; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1><i class="fas fa-bug"></i> Bug Report Dashboard</h1>
            <p>Comprehensive Testing Results</p>
        </div>
        
        <div class="stats-grid">
            <div class="stat-card critical">
                <h2><?php echo count($bugs); ?></h2>
                <p>Critical Bugs</p>
            </div>
            <div class="stat-card passed">
                <h2><?php echo count($passed); ?></h2>
                <p>Tests Passed</p>
            </div>
        </div>
    </div>
</body>
</html>
