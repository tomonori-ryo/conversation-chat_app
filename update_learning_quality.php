<?php
// update_learning_quality.php - 学習品質フィードバック処理API
require_once 'config.php';

class LearningQualityManager {
    private $pdo;
    
    public function __construct() {
        $this->pdo = getDBConnection();
    }
    
    public function updateLearningQuality($data) {
        try {
            // 学習データの品質を更新
            $stmt = $this->pdo->prepare("
                UPDATE ai_learning_system 
                SET user_feedback_rating = ?, 
                    response_quality_score = ?,
                    is_learned = TRUE
                WHERE id = ? AND user_id = ?
            ");
            
            $qualityScore = $this->calculateQualityScore($data['user_rating'], $data['user_comment']);
            
            $stmt->execute([
                $data['user_rating'],
                $qualityScore,
                $data['message_id'],
                $data['user_id']
            ]);
            
            // フィードバックデータを保存
            $this->saveFeedback($data);
            
            // 学習進捗を更新
            $this->updateLearningProgress($data['user_id']);
            
            // 学習パターンの成功率を更新
            $this->updatePatternSuccessRate($data);
            
            return ['success' => true, 'message' => '学習品質を更新しました'];
            
        } catch (Exception $e) {
            error_log("Learning quality update error: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
    
    private function calculateQualityScore($rating, $comment) {
        // ユーザー評価を0.0-1.0のスコアに変換
        $baseScore = ($rating - 1) / 4.0; // 1-5 → 0.0-1.0
        
        // コメントの長さと内容による補正
        $commentBonus = 0.0;
        if (!empty($comment)) {
            $commentLength = strlen($comment);
            if ($commentLength > 10) {
                $commentBonus += 0.1; // 詳細なフィードバック
            }
            if ($commentLength > 50) {
                $commentBonus += 0.05; // 非常に詳細なフィードバック
            }
            
            // 建設的なコメントの検出
            if (preg_match('/(改善|良く|悪い|修正|変更)/u', $comment)) {
                $commentBonus += 0.05;
            }
        }
        
        return min(1.0, $baseScore + $commentBonus);
    }
    
    private function saveFeedback($data) {
        try {
            // フィードバックタイプの判定
            $feedbackType = $this->determineFeedbackType($data['user_rating'], $data['user_comment']);
            
            // 改善提案の生成
            $improvementSuggestions = $this->generateImprovementSuggestions($data);
            
            $stmt = $this->pdo->prepare("
                INSERT INTO learning_feedback 
                (learning_data_id, user_id, user_rating, user_comment, feedback_type, improvement_suggestions)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            
            $stmt->execute([
                $data['message_id'],
                $data['user_id'],
                $data['user_rating'],
                $data['user_comment'] ?? '',
                $feedbackType,
                $improvementSuggestions
            ]);
            
        } catch (Exception $e) {
            error_log("Feedback save error: " . $e->getMessage());
        }
    }
    
    private function determineFeedbackType($rating, $comment) {
        if ($rating >= 4) {
            return 'positive';
        } elseif ($rating <= 2) {
            return 'negative';
        } else {
            return 'neutral';
        }
    }
    
    private function generateImprovementSuggestions($data) {
        $suggestions = [];
        
        if ($data['user_rating'] <= 2) {
            $suggestions[] = '応答の自然さを向上させる';
            $suggestions[] = '文脈理解の精度を高める';
            $suggestions[] = '感情理解の改善';
        }
        
        if ($data['user_rating'] <= 3) {
            $suggestions[] = 'より個人的な応答の提供';
            $suggestions[] = '会話の継続性の向上';
        }
        
        if (!empty($data['user_comment'])) {
            $suggestions[] = 'ユーザーの具体的な要望に対応';
        }
        
        return implode(', ', $suggestions);
    }
    
    private function updateLearningProgress($userId) {
        $today = date('Y-m-d');
        
        try {
            // 今日の学習統計を再計算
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
            
            // 学習進捗を更新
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
    
    private function updatePatternSuccessRate($data) {
        try {
            // 学習データからパターンタイプを取得
            $stmt = $this->pdo->prepare("
                SELECT learning_pattern_type 
                FROM ai_learning_system 
                WHERE id = ?
            ");
            
            $stmt->execute([$data['message_id']]);
            $learningData = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($learningData) {
                $patternType = $learningData['learning_pattern_type'];
                
                // パターンの成功率を更新
                $stmt = $this->pdo->prepare("
                    UPDATE learning_patterns 
                    SET success_rate = (
                        SELECT AVG(response_quality_score) 
                        FROM ai_learning_system 
                        WHERE user_id = ? AND learning_pattern_type = ?
                    )
                    WHERE user_id = ? AND pattern_type = ?
                ");
                
                $stmt->execute([
                    $data['user_id'],
                    $patternType,
                    $data['user_id'],
                    $patternType
                ]);
            }
            
        } catch (Exception $e) {
            error_log("Pattern success rate update error: " . $e->getMessage());
        }
    }
    
    // 学習品質統計の取得
    public function getQualityStatistics($userId) {
        try {
            $stmt = $this->pdo->prepare("
                SELECT 
                    COUNT(*) as total_feedback,
                    AVG(user_feedback_rating) as avg_rating,
                    AVG(response_quality_score) as avg_quality,
                    COUNT(CASE WHEN user_feedback_rating >= 4 THEN 1 END) as positive_feedback,
                    COUNT(CASE WHEN user_feedback_rating <= 2 THEN 1 END) as negative_feedback
                FROM ai_learning_system 
                WHERE user_id = ? AND user_feedback_rating > 0
            ");
            
            $stmt->execute([$userId]);
            $stats = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // 改善率の計算
            $stmt = $this->pdo->prepare("
                SELECT 
                    AVG(response_quality_score) as recent_quality
                FROM ai_learning_system 
                WHERE user_id = ? AND message_timestamp >= DATE_SUB(NOW(), INTERVAL 7 DAY)
            ");
            
            $stmt->execute([$userId]);
            $recentStats = $stmt->fetch(PDO::FETCH_ASSOC);
            
            $improvementRate = 0.0;
            if ($stats['avg_quality'] > 0 && $recentStats['recent_quality'] > 0) {
                $improvementRate = ($recentStats['recent_quality'] - $stats['avg_quality']) / $stats['avg_quality'];
            }
            
            return [
                'total_feedback' => $stats['total_feedback'],
                'average_rating' => round($stats['avg_rating'], 2),
                'average_quality' => round($stats['avg_quality'], 3),
                'positive_feedback_count' => $stats['positive_feedback'],
                'negative_feedback_count' => $stats['negative_feedback'],
                'improvement_rate' => round($improvementRate, 3)
            ];
            
        } catch (Exception $e) {
            error_log("Quality statistics error: " . $e->getMessage());
            return [];
        }
    }
}

// API処理
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input || !isset($input['message_id']) || !isset($input['user_rating']) || !isset($input['user_id'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Required fields missing']);
        exit;
    }
    
    $qualityManager = new LearningQualityManager();
    $result = $qualityManager->updateLearningQuality($input);
    
    header('Content-Type: application/json');
    echo json_encode($result);
    
} elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $userId = $_GET['user_id'] ?? null;
    
    if (!$userId) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'User ID required']);
        exit;
    }
    
    $qualityManager = new LearningQualityManager();
    $statistics = $qualityManager->getQualityStatistics($userId);
    
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'statistics' => $statistics]);
    
} else {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
}
?> 