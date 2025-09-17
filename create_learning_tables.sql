-- 長期的AI学習システム用データベーステーブル
-- このファイルをphpMyAdminで実行してください

-- 高度な学習データ管理テーブル
CREATE TABLE ai_learning_system (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  session_id VARCHAR(255),
  
  -- 会話データ
  user_message TEXT NOT NULL,
  ai_response TEXT NOT NULL,
  message_timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  
  -- 分析データ
  sentiment_analysis JSON,
  emotion_analysis JSON,
  topic_analysis JSON,
  intent_analysis JSON,
  context_data JSON,
  
  -- 学習品質データ
  user_feedback_rating INT DEFAULT 0, -- 1-5の評価
  response_quality_score FLOAT DEFAULT 0.0,
  learning_confidence FLOAT DEFAULT 0.0,
  
  -- 学習メタデータ
  learning_pattern_type ENUM('conversation', 'command', 'feedback', 'correction', 'search'),
  learning_priority INT DEFAULT 1, -- 1-5の優先度
  is_learned BOOLEAN DEFAULT FALSE,
  
  -- 統計データ
  response_time_ms INT,
  conversation_length INT,
  topic_continuity_score FLOAT,
  
  -- インデックスと制約
  INDEX idx_user_session (user_id, session_id),
  INDEX idx_quality (response_quality_score),
  INDEX idx_timestamp (message_timestamp),
  INDEX idx_pattern (learning_pattern_type),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- 学習進捗追跡テーブル
CREATE TABLE learning_progress (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  learning_date DATE,
  
  -- 日次学習統計
  total_conversations INT DEFAULT 0,
  high_quality_responses INT DEFAULT 0,
  user_satisfaction_avg FLOAT DEFAULT 0.0,
  learning_improvement_rate FLOAT DEFAULT 0.0,
  
  -- 学習分野別統計
  topic_mastery JSON, -- 各トピックの習熟度
  emotion_understanding JSON, -- 感情理解の精度
  context_awareness JSON, -- 文脈理解の精度
  
  -- 学習メタデータ
  session_count INT DEFAULT 0,
  total_learning_time_minutes INT DEFAULT 0,
  
  UNIQUE KEY unique_user_date (user_id, learning_date),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- 学習品質フィードバックテーブル
CREATE TABLE learning_feedback (
  id INT AUTO_INCREMENT PRIMARY KEY,
  learning_data_id INT NOT NULL,
  user_id INT NOT NULL,
  
  -- フィードバックデータ
  user_rating INT NOT NULL, -- 1-5の評価
  user_comment TEXT,
  feedback_timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  
  -- フィードバック分析
  feedback_type ENUM('positive', 'negative', 'neutral'),
  improvement_suggestions TEXT,
  
  -- 制約
  FOREIGN KEY (learning_data_id) REFERENCES ai_learning_system(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_rating (user_rating),
  INDEX idx_timestamp (feedback_timestamp)
);

-- 学習パターン分析テーブル
CREATE TABLE learning_patterns (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  
  -- パターンデータ
  pattern_type VARCHAR(100) NOT NULL,
  pattern_data JSON NOT NULL,
  success_rate FLOAT DEFAULT 0.0,
  usage_count INT DEFAULT 0,
  
  -- パターンメタデータ
  first_used TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  last_used TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  
  -- 制約
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_pattern_type (pattern_type),
  INDEX idx_success_rate (success_rate)
);

-- テーブル作成完了メッセージ
SELECT '長期的AI学習システム用テーブルの作成が完了しました！' as message; 