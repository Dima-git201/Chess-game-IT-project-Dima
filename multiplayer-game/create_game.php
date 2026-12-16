<?php

session_start();

require_once "config/database.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    ?>
    <!DOCTYPE html>
    <html lang="ru">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Создать игру</title>
        <link rel="stylesheet" href="css/style.css">
    </head>
    <body>
    <main class="container">
        <a class="back-link" href="index.php">← На главную</a>
        <h1>Выбери сторону</h1>
        <p>Кем будешь играть в этой партии?</p>
        <form method="POST" class="join-form side-form">
            <label class="side-choice">
                <input type="radio" name="color" value="w" checked>
                <span class="side-piece">♔</span>
                <span>Белые</span>
            </label>
            <label class="side-choice">
                <input type="radio" name="color" value="b">
                <span class="side-piece">♚</span>
                <span>Чёрные</span>
            </label>
            <button type="submit" class="button">Создать комнату</button>
        </form>
    </main>
    </body>
    </html>
    <?php
    exit;
}

$color = $_POST["color"] ?? "";
if (!in_array($color, ["w", "b"], true)) {
    http_response_code(400);
    exit("Выбрана неверная сторона.");
}

function generateRoomCode($length = 6)
{
    $characters = "ABCDEFGHJKLMNPQRSTUVWXYZ23456789";
    $code = "";

    for ($i = 0; $i < $length; $i++) {
        $code .= $characters[random_int(
            0,
            strlen($characters) - 1
        )];
    }

    return $code;
}

function initialBoard()
{
    return [
        ["br", "bn", "bb", "bq", "bk", "bb", "bn", "br"],
        ["bp", "bp", "bp", "bp", "bp", "bp", "bp", "bp"],
        [null, null, null, null, null, null, null, null],
        [null, null, null, null, null, null, null, null],
        [null, null, null, null, null, null, null, null],
        [null, null, null, null, null, null, null, null],
        ["wp", "wp", "wp", "wp", "wp", "wp", "wp", "wp"],
        ["wr", "wn", "wb", "wq", "wk", "wb", "wn", "wr"]
    ];
}

do {
    $room_code = generateRoomCode();

    $check = $conn->prepare(
        "SELECT id FROM games WHERE room_code = ?"
    );

    $check->bind_param("s", $room_code);
    $check->execute();

    $result = $check->get_result();

} while ($result->num_rows > 0);

$player_id = bin2hex(random_bytes(16));
$board = json_encode(initialBoard());
$playerWhite = $color === "w" ? $player_id : null;
$playerBlack = $color === "b" ? $player_id : null;

$stmt = $conn->prepare(
    "INSERT INTO games
    (room_code, player_white, player_black, board, current_turn, status, castling_rights)
    VALUES (?, ?, ?, ?, 'w', 'waiting', 'KQkq')"
);

$stmt->bind_param(
    "ssss",
    $room_code,
    $playerWhite,
    $playerBlack,
    $board
);

if (!$stmt->execute()) {
    die("Ошибка создания игры: " . $stmt->error);
}

$_SESSION["player_id"] = $player_id;
$_SESSION["room_code"] = $room_code;
$_SESSION["color"] = $color;

$stmt->close();
$conn->close();

header(
    "Location: game.php?room=" .
    urlencode($room_code)
);

exit;