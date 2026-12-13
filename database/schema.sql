-- SafeRoad schema（MySQL 8.0.16+）；[改] = 與原版不同之處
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
    -- [改] 重新匯入時沿用同一個 location_id
    -- 新增地點文字加經緯度的雜湊，重新匯入時用 upsert 沿用原 ID。
    location_key CHAR(64) NOT NULL,
    -- 地址分成: city(XX市)、district(XX鄉鎮市區)、address(其他說明，如XX路口)
    city VARCHAR(20),
    district VARCHAR(30),
    address VARCHAR(255),
    -- 經緯度
    latitude DECIMAL(10,7),
    longitude DECIMAL(10,7),

    -- 多加上時間戳記
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY uk_location_key (location_key),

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
    weather_name VARCHAR(50) NOT NULL,
    description VARCHAR(255),

    UNIQUE KEY uk_weather_name (weather_name)
) ENGINE=InnoDB;

-- 114 年資料中出現的天候值
INSERT INTO WeatherConditions (weather_id, weather_name) VALUES
    (1, '晴'), (2, '陰'), (3, '雨'), (4, '風'),
    (5, '霧或煙'), (6, '風沙'), (7, '雪');

-- 當事者類別（含行人、乘客、動物或堆置物，不只車輛）
CREATE TABLE VehicleTypes (
    vehicle_type_id INT AUTO_INCREMENT PRIMARY KEY,

    -- 大類別（機車、小貨車、人…），CSV 欄位: AI
    vehicle_category VARCHAR(50) NOT NULL,
    -- 子類別，CSV 欄位: AJ
    vehicle_name VARCHAR(100) NOT NULL,

    -- 子類別名稱會重複（多個大類別都有「自用」），須與大類別一起唯一
    UNIQUE KEY uk_vehicle_type (vehicle_category, vehicle_name)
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

    -- 政府資料沒有事故編號，由匯入程式產生
    source_key VARCHAR(150) NOT NULL,
    -- 固定的資料集代號
    source_dataset VARCHAR(100) NOT NULL,

    -- 西元年度，欄位: A
    source_year SMALLINT NOT NULL,
    accident_date DATE NOT NULL, -- 欄位: C
    accident_time TIME NOT NULL, -- 欄位: D
    accident_type ENUM('A1', 'A2') NOT NULL, -- 即 API 的 severity，欄位: E

    location_id BIGINT NOT NULL,
    weather_id INT,

    light VARCHAR(30),     -- 光線名稱，欄位: I
    road_type VARCHAR(30), -- 道路型態大類別名稱，欄位: L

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
    vehicle_type_id INT NOT NULL, 

    party_sequence INT NOT NULL, -- 當事者順位，欄位: AH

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

-- 備註改為屬於清單項目（一個項目一則）
-- 擁有者由 item_id → WatchlistItems → Watchlists.user_id 取得
CREATE TABLE Notes (
    note_id BIGINT AUTO_INCREMENT PRIMARY KEY,

    item_id BIGINT NOT NULL,

    note_content TEXT NOT NULL,

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY uk_note_item (item_id),

    FOREIGN KEY (item_id)
        REFERENCES WatchlistItems(item_id)
        ON DELETE CASCADE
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
