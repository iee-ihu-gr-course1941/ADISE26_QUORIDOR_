USE test;

CREATE TABLE IF NOT EXISTS games (
    game_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    status ENUM('initialized', 'started', 'ended', 'aborted')
        NOT NULL DEFAULT 'initialized',
    result ENUM('W', 'B', 'D') DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS players (
    game_id INT UNSIGNED NOT NULL,
    piece_color ENUM('W', 'B') NOT NULL,
    username VARCHAR(50) NOT NULL,
    walls_left TINYINT UNSIGNED NOT NULL DEFAULT 10,
    PRIMARY KEY (game_id, piece_color),
    UNIQUE KEY uq_game_username (game_id, username),
    CONSTRAINT chk_walls_left CHECK (walls_left BETWEEN 0 AND 10),
    FOREIGN KEY (game_id) REFERENCES games(game_id)
        ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS game_status (
    game_id INT UNSIGNED PRIMARY KEY,
    p_turn ENUM('W', 'B') NOT NULL DEFAULT 'W',
    last_change TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (game_id) REFERENCES games(game_id)
        ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS board (
    game_id INT UNSIGNED NOT NULL,
    piece_color ENUM('W', 'B') NOT NULL,
    x TINYINT UNSIGNED NOT NULL,
    y TINYINT UNSIGNED NOT NULL,
    PRIMARY KEY (game_id, piece_color),
    CONSTRAINT chk_board_coords CHECK (x BETWEEN 0 AND 8 AND y BETWEEN 0 AND 8),
    FOREIGN KEY (game_id, piece_color)
        REFERENCES players(game_id, piece_color)
        ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS walls (
    game_id INT UNSIGNED NOT NULL,
    wall_number TINYINT UNSIGNED NOT NULL,
    x TINYINT UNSIGNED NOT NULL,
    y TINYINT UNSIGNED NOT NULL,
    orientation ENUM('H', 'V') NOT NULL,
    PRIMARY KEY (game_id, wall_number),
    UNIQUE KEY uq_wall_coords (game_id, x, y, orientation),
    CONSTRAINT chk_wall_coords CHECK (x BETWEEN 0 AND 7 AND y BETWEEN 0 AND 7),
    FOREIGN KEY (game_id) REFERENCES games(game_id)
        ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS moves (
    game_id INT UNSIGNED NOT NULL,
    move_number INT UNSIGNED NOT NULL,
    piece_color ENUM('W', 'B') NOT NULL,
    action_type ENUM('pawn', 'wall') NOT NULL,
    from_x TINYINT UNSIGNED DEFAULT NULL,
    from_y TINYINT UNSIGNED DEFAULT NULL,
    to_x TINYINT UNSIGNED DEFAULT NULL,
    to_y TINYINT UNSIGNED DEFAULT NULL,
    wall_x TINYINT UNSIGNED DEFAULT NULL,
    wall_y TINYINT UNSIGNED DEFAULT NULL,
    wall_orientation ENUM('H', 'V') DEFAULT NULL,
    played_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (game_id, move_number),
    CONSTRAINT chk_move_payload CHECK (
        (action_type = 'pawn' AND from_x BETWEEN 0 AND 8 AND from_y BETWEEN 0 AND 8
                              AND to_x BETWEEN 0 AND 8 AND to_y BETWEEN 0 AND 8
                              AND wall_x IS NULL AND wall_y IS NULL AND wall_orientation IS NULL)
        OR
        (action_type = 'wall' AND wall_x BETWEEN 0 AND 7 AND wall_y BETWEEN 0 AND 7
                              AND wall_orientation IN ('H', 'V')
                              AND from_x IS NULL AND from_y IS NULL AND to_x IS NULL AND to_y IS NULL)
    ),
    FOREIGN KEY (game_id) REFERENCES games(game_id)
        ON DELETE CASCADE
) ENGINE=InnoDB;
