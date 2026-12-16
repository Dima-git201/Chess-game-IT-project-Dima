<?php

session_start();

require_once "config/database.php";
require_once "chess_rules.php";

header("Content-Type: application/json; charset=utf-8");

if (!isset($_GET["room"])) {
    echo json_encode([
        "success" => false,
        "error" => "Комната не указана."
    ]);

    exit;
}

$room = strtoupper(trim($_GET["room"]));

$stmt = $conn->prepare(
        "SELECT board, current_turn, status, winner,
            player_white, player_black, rematch_white, rematch_black,
            rematch_room_code
     FROM games
     WHERE room_code = ?"
);

$stmt->bind_param("s", $room);
$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode([
        "success" => false,
        "error" => "Комната не найдена."
    ]);

    exit;
}

$game = $result->fetch_assoc();
$board = json_decode($game["board"], true);
$viewerIsWhite = ($_SESSION["player_id"] ?? null) === $game["player_white"];

echo json_encode([
    "success" => true,
    "board" => $board,
    "current_turn" => $game["current_turn"],
    "status" => $game["status"],
    "winner" => $game["winner"],
    "rematch" => [
          "requested" => $viewerIsWhite
            ? (bool)$game["rematch_white"]
            : (bool)$game["rematch_black"],
          "opponent_requested" => $viewerIsWhite
            ? (bool)$game["rematch_black"]
            : (bool)$game["rematch_white"],
        "room" => $game["rematch_room_code"]
    ],
    "in_check" => chess_is_in_check($board, $game["current_turn"]),
    "players" => [
        "white" => $game["player_white"] !== null,
        "black" => $game["player_black"] !== null
    ]
]);