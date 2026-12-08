CREATE DATABASE IF NOT EXISTS saferoad
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE saferoad;

CREATE TABLE Users (
    user_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL,
    email VARCHAR(100) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('user', 'admin') NOT NULL DEFAULT 'user',
    -- 多加上時間戳記
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    
    -- 設定uniquekey
    UNIQUE KEY uk_users_username (username),
    UNIQUE KEY uk_users_email (email)
) ENGINE=InnoDB;

CREATE TABLE Locations (
    location_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    -- 地址分成: city(XX市)、district(XX鄉鎮市區)、address(其他說明，如XX路口)
    city VARCHAR(20),
    district VARCHAR(30),
    address VARCHAR(255),
    -- 經緯度
    latitude DECIMAL(10,7),
    longitude DECIMAL(10,7),
    
    -- 多加上時間戳記
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    
    -- 經緯度檢查
    CHECK (
        latitude IS NULL
        OR latitude BETWEEN -90 AND 90
    ),

    CHECK (
        longitude IS NULL
        OR longitude BETWEEN -180 AND 180
    )
) ENGINE=InnoDB;

CREATE TABLE WeatherConditions (
    weather_id INT AUTO_INCREMENT PRIMARY KEY,
    weather_name VARCHAR(50) NOT NULL, --晴、雨、陰
    description VARCHAR(255),

    UNIQUE KEY uk_weather_name (weather_name)
) ENGINE=InnoDB;

CREATE TABLE VehicleTypes (
    vehicle_type_id INT AUTO_INCREMENT PRIMARY KEY,

    -- 詳細名稱
    vehicle_name VARCHAR(100) NOT NULL,

    -- 車種:機車、小客車、人、慢車
    vehicle_category VARCHAR(50),

    UNIQUE KEY uk_vehicle_name (vehicle_name)
) ENGINE=InnoDB;

-- 管理者功能：批次匯入
CREATE TABLE ImportBatches (
    batch_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    source_year SMALLINT NOT NULL,
    accident_type VARCHAR(10),
    source_file VARCHAR(255) NOT NULL,
    file_hash CHAR(64),
    total_rows INT NOT NULL DEFAULT 0,
    success_rows INT NOT NULL DEFAULT 0,
    failed_rows INT NOT NULL DEFAULT 0,

    import_status ENUM(
        'pending',
        'processing',
        'completed',
        'partial',
        'failed'
    ) NOT NULL DEFAULT 'pending',

    started_at DATETIME,
    completed_at DATETIME,
    created_by BIGINT,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (created_by)
        REFERENCES Users(user_id)
        ON DELETE SET NULL
) ENGINE=InnoDB;

-- 事故紀錄
CREATE TABLE Accidents (
    accident_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    
    -- 政府原始事故識別碼，或經驗證後產生的事故識別碼。
    source_key VARCHAR(150) NOT NULL,
    -- 資料來源識別，例如某年度 A1 或 A2 資料集
    source_dataset VARCHAR(100) NOT NULL,
    -- 資料所屬年度
    source_year SMALLINT NOT NULL,

    accident_date DATE,
    accident_time TIME,
    accident_type VARCHAR(10),

    location_id BIGINT,
    weather_id INT,

    deaths INT,
    injuries INT,

    batch_id BIGINT,

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY uk_accident_source (
        source_dataset,
        source_year,
        source_key
    ),

    FOREIGN KEY (location_id)
        REFERENCES Locations(location_id)
        ON DELETE RESTRICT,

    FOREIGN KEY (weather_id)
        REFERENCES WeatherConditions(weather_id)
        ON DELETE RESTRICT,

    FOREIGN KEY (batch_id)
        REFERENCES ImportBatches(batch_id)
        ON DELETE SET NULL,

    CHECK (deaths IS NULL OR deaths >= 0),
    CHECK (injuries IS NULL OR injuries >= 0)
) ENGINE=InnoDB;

CREATE TABLE AccidentVehicles (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,

    accident_id BIGINT NOT NULL,
    vehicle_type_id INT,

    party_sequence INT,
    age SMALLINT,
    gender VARCHAR(20),

    protective_equipment VARCHAR(100),
    cause VARCHAR(255),

    FOREIGN KEY (accident_id)
        REFERENCES Accidents(accident_id)
        ON DELETE RESTRICT,

    FOREIGN KEY (vehicle_type_id)
        REFERENCES VehicleTypes(vehicle_type_id)
        ON DELETE RESTRICT,

    UNIQUE KEY uk_accident_party (
        accident_id,
        party_sequence
    ),

    CHECK (age IS NULL OR age >= 0)
) ENGINE=InnoDB;

-- 收藏條件
CREATE TABLE SavedFilters (
    filter_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT NOT NULL,

    filter_name VARCHAR(100) NOT NULL,
    filter_json JSON NOT NULL,

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id)
        REFERENCES Users(user_id)
        ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE Watchlists (
    watchlist_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT NOT NULL,

    list_name VARCHAR(100) NOT NULL,
    description TEXT,

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (user_id)
        REFERENCES Users(user_id)
        ON DELETE CASCADE
) ENGINE=InnoDB;

-- 清單項目
CREATE TABLE WatchlistItems (
    item_id BIGINT AUTO_INCREMENT PRIMARY KEY,

    watchlist_id BIGINT NOT NULL,
    location_id BIGINT NULL,
    accident_id BIGINT NULL,

    added_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (watchlist_id)
        REFERENCES Watchlists(watchlist_id)
        ON DELETE CASCADE,

    FOREIGN KEY (location_id)
        REFERENCES Locations(location_id)
        ON DELETE RESTRICT,

    FOREIGN KEY (accident_id)
        REFERENCES Accidents(accident_id)
        ON DELETE RESTRICT,

    -- 只能收藏地點或單筆事故其中一種
    CONSTRAINT chk_watchlist_target
        CHECK (
            (location_id IS NOT NULL AND accident_id IS NULL)
            OR
            (location_id IS NULL AND accident_id IS NOT NULL)
        ),

    -- 同一清單不能重複收藏同一地點
    UNIQUE KEY uk_watchlist_location (
        watchlist_id,
        location_id
    ),

    -- 同一清單不能重複收藏同一事故
    UNIQUE KEY uk_watchlist_accident (
        watchlist_id,
        accident_id
    )
) ENGINE=InnoDB;

CREATE TABLE Notes (
    note_id BIGINT AUTO_INCREMENT PRIMARY KEY,

    user_id BIGINT NOT NULL,
    location_id BIGINT NOT NULL,

    note_content TEXT NOT NULL,

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (user_id)
        REFERENCES Users(user_id)
        ON DELETE CASCADE,

    FOREIGN KEY (location_id)
        REFERENCES Locations(location_id)
        ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE ImportErrors (
    error_id BIGINT AUTO_INCREMENT PRIMARY KEY,

    batch_id BIGINT NOT NULL,
    rownumber INT,
    error_type VARCHAR(100),
    error_message TEXT,
    raw_data JSON,

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (batch_id)
        REFERENCES ImportBatches(batch_id)
        ON DELETE CASCADE
) ENGINE=InnoDB;