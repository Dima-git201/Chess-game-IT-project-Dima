CREATE TABLE games (
    id INT NOT NULL AUTO_INCREMENT,
    room_code VARCHAR(6) NOT NULL,
    player_white CHAR(32) DEFAULT NULL,
    player_black CHAR(32) DEFAULT NULL,
    board LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
    current_turn ENUM('w', 'b') NOT NULL DEFAULT 'w',
    status ENUM('waiting', 'playing', 'finished') NOT NULL DEFAULT 'waiting',
    winner ENUM('w', 'b') DEFAULT NULL,
    castling_rights VARCHAR(4) NOT NULL DEFAULT '',
    rematch_white TINYINT(1) NOT NULL DEFAULT 0,
    rematch_black TINYINT(1) NOT NULL DEFAULT 0,
    rematch_room_code VARCHAR(6) DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY room_code (room_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
