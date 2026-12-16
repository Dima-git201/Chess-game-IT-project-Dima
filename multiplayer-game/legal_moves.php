<?php

session_start();

require_once "config/database.php";
require_once "chess_rules.php";

header("Content-Type: application/json; charset=utf-8");

$room = strtoupper(trim($_GET["room"] ?? ""));
$row = filter_var($_GET["row"] ?? null, FILTER_VALIDATE_INT);
$col = filter_var($_GET["col"] ?? null, FILTER_VALIDATE_INT);
$playerId = $_SESSION["player_id"] ?? null;

if ($room === "" || $row === false || $col === false || $playerId === null) {
    echo json_encode(["success" => false, "error" => "Неверные данные запроса."]);
    exit;
}

$stmt = $conn->prepare(
    "SELECT board, current_turn, status, player_white, player_black, castling_rights
     FROM games
     WHERE room_code = ?"
);
$stmt->bind_param("s", $room);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode(["success" => false, "error" => "Комната не найдена."]);
    exit;
}

$game = $result->fetch_assoc();
$color = $playerId === $game["player_white"] ? "w" : (
    $playerId === $game["player_black"] ? "b" : null
);

if ($color === null || $game["status"] !== "playing" || $game["current_turn"] !== $color) {
    echo json_encode(["success" => true, "moves" => []]);
    exit;
}

$board = json_decode($game["board"], true);
if (!is_array($board) || count($board) !== 8) {
    echo json_encode(["success" => false, "error" => "Состояние доски повреждено."]);
    exit;
}

echo json_encode([
    "success" => true,
    "moves" => chess_get_legal_moves(
        $board,
        $row,
        $col,
        $color,
        $game["castling_rights"]
    )
]);
