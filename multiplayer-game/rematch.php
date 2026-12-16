<?php

session_start();

require_once "config/database.php";

header("Content-Type: application/json; charset=utf-8");

$data = json_decode(file_get_contents("php://input"), true);
$room = strtoupper(trim($data["room"] ?? ""));
$playerId = $_SESSION["player_id"] ?? null;

if ($room === "" || $playerId === null) {
    echo json_encode(["success" => false, "error" => "Неверный запрос."]);
    exit;
}

$conn->begin_transaction();
$stmt = $conn->prepare("SELECT * FROM games WHERE room_code = ? FOR UPDATE");
$stmt->bind_param("s", $room);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows !== 1) {
    $conn->rollback();
    echo json_encode(["success" => false, "error" => "Комната не найдена."]);
    exit;
}

$game = $result->fetch_assoc();
if ($game["status"] !== "finished") {
    $conn->rollback();
    echo json_encode(["success" => false, "error" => "Реванш доступен после завершения партии."]);
    exit;
}

if ($playerId === $game["player_white"]) {
    $requestColumn = "rematch_white";
} elseif ($playerId === $game["player_black"]) {
    $requestColumn = "rematch_black";
} else {
    $conn->rollback();
    echo json_encode(["success" => false, "error" => "Вы не участник этой игры."]);
    exit;
}

if ($game["rematch_room_code"] === null) {
    $request = $conn->prepare("UPDATE games SET $requestColumn = 1 WHERE id = ?");
    $request->bind_param("i", $game["id"]);
    $request->execute();
    $game[$requestColumn] = 1;
}

if ($game["rematch_white"] && $game["rematch_black"] && $game["rematch_room_code"] === null) {
    do {
        $nextRoom = "";
        $characters = "ABCDEFGHJKLMNPQRSTUVWXYZ23456789";
        for ($index = 0; $index < 6; $index++) {
            $nextRoom .= $characters[random_int(0, strlen($characters) - 1)];
        }
        $check = $conn->prepare("SELECT id FROM games WHERE room_code = ?");
        $check->bind_param("s", $nextRoom);
        $check->execute();
        $exists = $check->get_result()->num_rows > 0;
    } while ($exists);

    $initialBoard = [
        ["br", "bn", "bb", "bq", "bk", "bb", "bn", "br"],
        array_fill(0, 8, "bp"),
        array_fill(0, 8, null),
        array_fill(0, 8, null),
        array_fill(0, 8, null),
        array_fill(0, 8, null),
        array_fill(0, 8, "wp"),
        ["wr", "wn", "wb", "wq", "wk", "wb", "wn", "wr"]
    ];
    $board = json_encode($initialBoard);
    $newWhite = $game["player_black"];
    $newBlack = $game["player_white"];

    $insert = $conn->prepare(
        "INSERT INTO games
         (room_code, player_white, player_black, board, current_turn, status, castling_rights)
         VALUES (?, ?, ?, ?, 'w', 'playing', 'KQkq')"
    );
    $insert->bind_param("ssss", $nextRoom, $newWhite, $newBlack, $board);
    $insert->execute();

    $saveRoom = $conn->prepare("UPDATE games SET rematch_room_code = ? WHERE id = ?");
    $saveRoom->bind_param("si", $nextRoom, $game["id"]);
    $saveRoom->execute();
    $game["rematch_room_code"] = $nextRoom;
}

$nextRoom = $game["rematch_room_code"];
$conn->commit();

echo json_encode([
    "success" => true,
    "ready" => $nextRoom !== null,
    "room" => $nextRoom,
    "opponent_ready" => $requestColumn === "rematch_white"
        ? (bool)$game["rematch_black"]
        : (bool)$game["rematch_white"]
]);
