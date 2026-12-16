<?php

session_start();

require_once "config/database.php";

if (!isset($_GET["room"])) {
    die("Комната не указана.");
}

$room = strtoupper(trim($_GET["room"]));

$stmt = $conn->prepare(
    "SELECT * FROM games WHERE room_code = ?"
);

$stmt->bind_param("s", $room);
$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows === 0) {
    die("Комната не найдена.");
}

$game = $result->fetch_assoc();

$player_id = $_SESSION["player_id"] ?? null;

if ($player_id === null) {
    die("Сначала войдите в игру.");
}

if ($player_id === $game["player_white"]) {

    $color = "w";

} elseif ($player_id === $game["player_black"]) {

    $color = "b";

} else {

    die("Вы не являетесь игроком этой комнаты.");
}

$color_name = $color === "w" ? "Белые" : "Чёрные";

?>

<!DOCTYPE html>
<html lang="ru">
<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Online Chess</title>

    <link rel="stylesheet" href="css/style.css?v=<?php echo filemtime(__DIR__ . '/css/style.css'); ?>">

</head>
<body>

<div class="game-container">

    <h1>♟ Online Chess</h1>

    <p>
        Комната:
        <strong><?php echo htmlspecialchars($room); ?></strong>
    </p>

    <p>
        Вы играете за:
        <strong><?php echo $color_name; ?></strong>
    </p>

    <p id="game-status">
        Загрузка игры...
    </p>

        <div class="board-wrap">
            <div id="rank-labels" class="rank-labels" aria-hidden="true"></div>
            <div class="board-and-files">
                <div id="chessboard" class="chessboard"></div>
                <div id="file-labels" class="file-labels" aria-hidden="true"></div>
            </div>
        </div>

        <button id="rematch-button" class="button rematch-button" type="button" hidden>
            ♟ Реванш
        </button>

        <section class="music-controls" aria-label="Фоновая музыка">
            <button id="music-toggle" class="music-toggle" type="button" aria-label="Включить музыку" title="Включить музыку">
                ▶
            </button>
            <label class="music-volume" for="music-volume">
                <span aria-hidden="true">♪</span>
                <input id="music-volume" type="range" min="0" max="100" value="24" aria-label="Громкость музыки">
            </label>
            <audio id="background-music" src="assets/background-music.mp3" loop preload="none"></audio>
        </section>

</div>

<script>
    window.GAME_ROOM = <?php echo json_encode($room); ?>;
    window.PLAYER_COLOR = <?php echo json_encode($color); ?>;
</script>

<script src="js/game.js?v=<?php echo filemtime(__DIR__ . '/js/game.js'); ?>"></script>

</body>
</html>