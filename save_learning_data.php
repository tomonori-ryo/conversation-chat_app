<?php
// save_learning_data.php - 高度な学習データ保存API
require_once 'config.php';

class AdvancedLearningSystem {
    private $pdo;
    
    public function __construct() {
        $this->pdo = getDBConnection();
    }
    
    public function saveLearningData($data) {
        try {
            // 学習データの保存
            $stmt = $this->pdo->prepare("
                INSERT INTO ai_learning_system 
                (user_id, session_id, user_message, ai_response, sentiment_analysis, 
                 emotion_analysis, topic_analysis, intent_analysis, context_data,
                 response_quality_score, learning_confidence, learning_pattern_type,
                 response_time_ms, conversation_length, topic_continuity_score)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            
            $stmt->execute([
                $data['user_id'],
                $data['session_id'],
                $data['user_message'],
                $data['ai_response'],
                json_encode($data['sentiment_analysis'] ?? []),
                json_encode($data['emotion_analysis'] ?? []),
                json_encode($data['topic_analysis'] ?? ''),
                json_encode($data['intent_analysis'] ?? ''),
                json_encode($data['context_data'] ?? []),
                $data['response_quality_score'] ?? 0.0,
                $data['learning_confidence'] ?? 0.0,
                $data['learning_pattern_type'] ?? 'conversation',
                $data['response_time_ms'] ?? 0,
                $data['conversation_length'] ?? 0,
                $data['topic_continuity_score'] ?? 0.0
            ]);
            
            $learningId = $this->pdo->lastInsertId();
            
            // 学習進捗の更新
            $this->updateLearningProgress($data['user_id']);
            
            // 学習パターンの分析と保存
            $this->analyzeAndSavePattern($data);
            
            return ['success' => true, 'learning_id' => $learningId];
            
        } catch (Exception $e) {
            error_log("Learning data save error: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
    
    private function updateLearningProgress($userId) {
        $today = date('Y-m-d');
        
        try {
            // 今日の学習統計を取得
            $stmt = $this->pdo->prepare("
                SELECT 
                    COUNT(*) as total_conversations,
                    AVG(response_quality_score) as avg_quality,
                    AVG(user_feedback_rating) as avg_satisfaction,
                    COUNT(CASE WHEN response_quality_score > 0.7 THEN 1 END) as high_quality_responses
                FROM ai_learning_system 
                WHERE user_id = ? AND DATE(message_timestamp) = ?
            ");
            
            $stmt->execute([$userId, $today]);
            $stats = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // 学習進捗を更新または作成
            $stmt = $this->pdo->prepare("
                INSERT INTO learning_progress 
                (user_id, learning_date, total_conversations, high_quality_responses, user_satisfaction_avg)
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                total_conversations = VALUES(total_conversations),
                high_quality_responses = VALUES(high_quality_responses),
                user_satisfaction_avg = VALUES(user_satisfaction_avg)
            ");
            
            $stmt->execute([
                $userId, 
                $today, 
                $stats['total_conversations'], 
                $stats['high_quality_responses'],
                $stats['avg_satisfaction'] ?? 0.0
            ]);
            
        } catch (Exception $e) {
            error_log("Learning progress update error: " . $e->getMessage());
        }
    }
    
    private function analyzeAndSavePattern($data) {
        try {
            // パターンの種類を判定
            $patternType = $this->determinePatternType($data);
            
            // パターンデータの作成
            $patternData = [
                'user_message_pattern' => $this->extractMessagePattern($data['user_message']),
                'ai_response_pattern' => $this->extractResponsePattern($data['ai_response']),
                'context_pattern' => $data['context_data'] ?? [],
                'quality_score' => $data['response_quality_score'] ?? 0.0
            ];
            
            // 既存パターンの確認
            $stmt = $this->pdo->prepare("
                SELECT id, usage_count, success_rate 
                FROM learning_patterns 
                WHERE user_id = ? AND pattern_type = ?
            ");
            
            $stmt->execute([$data['user_id'], $patternType]);
            $existingPattern = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($existingPattern) {
                // 既存パターンの更新
                $newUsageCount = $existingPattern['usage_count'] + 1;
                $newSuccessRate = (($existingPattern['success_rate'] * $existingPattern['usage_count']) + 
                                 ($data['response_quality_score'] ?? 0.0)) / $newUsageCount;
                
                $stmt = $this->pdo->prepare("
                    UPDATE learning_patterns 
                    SET usage_count = ?, success_rate = ?, last_used = CURRENT_TIMESTAMP
                    WHERE id = ?
                ");
                
                $stmt->execute([$newUsageCount, $newSuccessRate, $existingPattern['id']]);
                
            } else {
                // 新しいパターンの作成
                $stmt = $this->pdo->prepare("
                    INSERT INTO learning_patterns 
                    (user_id, pattern_type, pattern_data, success_rate, usage_count)
                    VALUES (?, ?, ?, ?, 1)
                ");
                
                $stmt->execute([
                    $data['user_id'],
                    $patternType,
                    json_encode($patternData),
                    $data['response_quality_score'] ?? 0.0
                ]);
            }
            
        } catch (Exception $e) {
            error_log("Pattern analysis error: " . $e->getMessage());
        }
    }
    
    private function determinePatternType($data) {
        $message = strtolower($data['user_message']);
        $intent = $data['intent_analysis'] ?? '';
        
        if (strpos($message, '検索') !== false || strpos($message, '調べて') !== false) {
            return 'search';
        } elseif (strpos($message, '名前') !== false || strpos($message, '呼び方') !== false) {
            return 'command';
        } elseif (strpos($message, 'ありがとう') !== false || strpos($message, '感謝') !== false) {
            return 'gratitude';
        } elseif (strpos($message, 'こんにちは') !== false || strpos($message, 'おはよう') !== false) {
            return 'greeting';
        } elseif ($intent === 'question') {
            return 'question';
        } else {
            return 'conversation';
        }
    }
    
    private function extractMessagePattern($message) {
        // メッセージのパターンを抽出（個人情報を除く）
        $pattern = preg_replace('/\d+/', '[NUMBER]', $message);
        $pattern = preg_replace('/[一-龯]+さん/', '[NAME]', $pattern);
        $pattern = preg_replace('/[一-龯]+くん/', '[NAME]', $pattern);
        
        return $pattern;
    }
    
    private function extractResponsePattern($response) {
        // レスポンスのパターンを抽出
        $pattern = preg_replace('/\d+/', '[NUMBER]', $response);
        $pattern = preg_replace('/[一-龯]+さん/', '[NAME]', $pattern);
        
        return $pattern;
    }
    
    // 学習データの取得
    public function getLearningData($userId, $limit = 100) {
        try {
            $stmt = $this->pdo->prepare("
                SELECT * FROM ai_learning_system 
                WHERE user_id = ? 
                ORDER BY message_timestamp DESC 
                LIMIT ?
            ");
            
            $stmt->execute([$userId, $limit]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (Exception $e) {
            error_log("Learning data fetch error: " . $e->getMessage());
            return [];
        }
    }
    
    // 学習進捗の取得
    public function getLearningProgress($userId) {
        try {
            $stmt = $this->pdo->prepare("
                SELECT * FROM learning_progress 
                WHERE user_id = ? 
                ORDER BY learning_date DESC 
                LIMIT 30
            ");
            
            $stmt->execute([$userId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (Exception $e) {
            error_log("Learning progress fetch error: " . $e->getMessage());
            return [];
        }
    }
    
    // 学習パターンの取得
    public function getLearningPatterns($userId, $patternType = null) {
        try {
            $sql = "SELECT * FROM learning_patterns WHERE user_id = ?";
            $params = [$userId];
            
            if ($patternType) {
                $sql .= " AND pattern_type = ?";
                $params[] = $patternType;
            }
            
            $sql .= " ORDER BY success_rate DESC, usage_count DESC";
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (Exception $e) {
            error_log("Learning patterns fetch error: " . $e->getMessage());
            return [];
        }
    }
}

// API処理
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid input data']);
        exit;
    }
    
    $learningSystem = new AdvancedLearningSystem();
    $result = $learningSystem->saveLearningData($input);
    
    header('Content-Type: application/json');
    echo json_encode($result);
    
} elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $userId = $_GET['user_id'] ?? null;
    $action = $_GET['action'] ?? 'progress';
    
    if (!$userId) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'User ID required']);
        exit;
    }
    
    $learningSystem = new AdvancedLearningSystem();
    
    switch ($action) {
        case 'data':
            $data = $learningSystem->getLearningData($userId);
            break;
        case 'progress':
            $data = $learningSystem->getLearningProgress($userId);
            break;
        case 'patterns':
            $patternType = $_GET['pattern_type'] ?? null;
            $data = $learningSystem->getLearningPatterns($userId, $patternType);
            break;
        default:
            $data = $learningSystem->getLearningProgress($userId);
    }
    
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'data' => $data]);
    
} else {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
}
?> 