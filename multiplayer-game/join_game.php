<?php

session_start();

require_once "config/database.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $room_code = strtoupper(
        trim($_POST["room_code"] ?? "")
    );

    if (!preg_match("/^[A-Z0-9]{6}$/", $room_code)) {
        $error = "Введите правильный код комнаты.";
    } else {

        $stmt = $conn->prepare(
            "SELECT id, player_white, player_black
             FROM games
             WHERE room_code = ?"
        );

        $stmt->bind_param("s", $room_code);
        $stmt->execute();

        $result = $stmt->get_result();

        if ($result->num_rows === 0) {

            $error = "Комната не найдена.";

        } else {

            $game = $result->fetch_assoc();

            if ($game["player_white"] !== null && $game["player_black"] !== null) {

                $error = "В комнате уже два игрока.";

            } else {

                $player_id = bin2hex(random_bytes(16));
                $joiningColor = $game["player_white"] === null ? "w" : "b";
                $playerColumn = $joiningColor === "w" ? "player_white" : "player_black";

                $update = $conn->prepare(
                    "UPDATE games SET $playerColumn = ?, status = 'playing'
                     WHERE id = ? AND $playerColumn IS NULL"
                );

                $update->bind_param(
                    "si",
                    $player_id,
                    $game["id"]
                );

                $update->execute();

                if ($update->affected_rows === 1) {

                    $_SESSION["player_id"] = $player_id;
                    $_SESSION["room_code"] = $room_code;
                    $_SESSION["color"] = $joiningColor;

                    header(
                        "Location: game.php?room=" .
                        urlencode($room_code)
                    );

                    exit;

                } else {

                    $error = "Не удалось подключиться к комнате.";
                }
            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="ru">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Присоединиться к игре</title>

    <link rel="stylesheet" href="css/style.css">

</head>

<body>

<div class="container">

    <h1>Присоединиться</h1>

    <?php if ($error !== ""): ?>

        <p class="error">
            <?php echo htmlspecialchars($error); ?>
        </p>

    <?php endif; ?>

    <form method="POST" class="join-form">

        <label for="room_code">
            Код комнаты
        </label>

        <input
            id="room_code"
            name="room_code"
            type="text"
            maxlength="6"
            placeholder="Например, A7K29F"
            required
        >

        <button type="submit" class="button">
            Войти в игру
        </button>

    </form>

    <p>
        <a href="index.php">Вернуться на главную</a>
    </p>

</div>

</body>

</html>