<?php

session_start();

require_once "config/database.php";
require_once "chess_rules.php";

header("Content-Type: application/json; charset=utf-8");

$data = json_decode(
    file_get_contents("php://input"),
    true
);

if (
    !isset($data["room"]) ||
    !isset($data["from"]) ||
    !isset($data["to"])
) {
    echo json_encode([
        "success" => false,
        "error" => "Неверные данные хода."
    ]);

    exit;
}

$room = strtoupper(trim($data["room"]));

$fromRow = (int)$data["from"]["row"];
$fromCol = (int)$data["from"]["col"];

$toRow = (int)$data["to"]["row"];
$toCol = (int)$data["to"]["col"];

if (
    $fromRow < 0 || $fromRow > 7 ||
    $fromCol < 0 || $fromCol > 7 ||
    $toRow < 0 || $toRow > 7 ||
    $toCol < 0 || $toCol > 7
) {
    echo json_encode([
        "success" => false,
        "error" => "Клетка находится вне доски."
    ]);

    exit;
}

$player_id = $_SESSION["player_id"] ?? null;

if ($player_id === null) {
    echo json_encode([
        "success" => false,
        "error" => "Игрок не авторизован."
    ]);

    exit;
}

$stmt = $conn->prepare(
    "SELECT * FROM games
     WHERE room_code = ?
     FOR UPDATE"
);

$conn->begin_transaction();

$stmt->bind_param("s", $room);
$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows === 0) {

    $conn->rollback();

    echo json_encode([
        "success" => false,
        "error" => "Комната не найдена."
    ]);

    exit;
}

$game = $result->fetch_assoc();

if ($player_id === $game["player_white"]) {
    $color = "w";
} elseif ($player_id === $game["player_black"]) {
    $color = "b";
} else {

    $conn->rollback();

    echo json_encode([
        "success" => false,
        "error" => "Вы не участник этой игры."
    ]);

    exit;
}

if ($game["status"] !== "playing") {

    $conn->rollback();

    echo json_encode([
        "success" => false,
        "error" => "Игра ещё не началась или уже завершена."
    ]);

    exit;
}

if ($game["current_turn"] !== $color) {

    $conn->rollback();

    echo json_encode([
        "success" => false,
        "error" => "Сейчас ход другого игрока."
    ]);

    exit;
}

$board = json_decode($game["board"], true);

$piece = $board[$fromRow][$fromCol];

if ($piece === null || !str_starts_with($piece, $color)) {

    $conn->rollback();

    echo json_encode([
        "success" => false,
        "error" => "Нельзя выбрать эту фигуру."
    ]);

    exit;
}

$castlingRights = $game["castling_rights"] ?? "";
$legalMoves = chess_get_legal_moves(
    $board,
    $fromRow,
    $fromCol,
    $color,
    $castlingRights
);
$isLegalMove = false;
foreach ($legalMoves as [$legalRow, $legalCol]) {
    if ($legalRow === $toRow && $legalCol === $toCol) {
        $isLegalMove = true;
        break;
    }
}

if (!$isLegalMove) {
    $conn->rollback();
    echo json_encode([
        "success" => false,
        "error" => "Такой ход запрещён правилами шахмат."
    ]);
    exit;
}

$capturedPiece = $board[$toRow][$toCol];
$board[$toRow][$toCol] = $piece;
$board[$fromRow][$fromCol] = null;

if ($piece[1] === "k" && abs($toCol - $fromCol) === 2) {
    $rookFromCol = $toCol === 6 ? 7 : 0;
    $rookToCol = $toCol === 6 ? 5 : 3;
    $board[$toRow][$rookToCol] = $board[$toRow][$rookFromCol];
    $board[$toRow][$rookFromCol] = null;
}

if ($piece[1] === "k") {
    $castlingRights = str_replace($color === "w" ? ["K", "Q"] : ["k", "q"], "", $castlingRights);
}

if ($piece[1] === "r") {
    $rookRights = [
        "7:0" => "Q",
        "7:7" => "K",
        "0:0" => "q",
        "0:7" => "k"
    ];
    $startSquare = $fromRow . ":" . $fromCol;
    if (isset($rookRights[$startSquare])) {
        $castlingRights = str_replace($rookRights[$startSquare], "", $castlingRights);
    }
}

if ($capturedPiece !== null && $capturedPiece[1] === "r") {
    $capturedRookRights = [
        "7:0" => "Q",
        "7:7" => "K",
        "0:0" => "q",
        "0:7" => "k"
    ];
    $capturedSquare = $toRow . ":" . $toCol;
    if (isset($capturedRookRights[$capturedSquare])) {
        $castlingRights = str_replace($capturedRookRights[$capturedSquare], "", $castlingRights);
    }
}

if ($piece[1] === "p" && ($toRow === 0 || $toRow === 7)) {
    $board[$toRow][$toCol] = $color . "q";
}

$new_board = json_encode($board);

$next_turn = $color === "w" ? "b" : "w";
$next_status = "playing";
$winner = null;

if (!chess_has_legal_move($board, $next_turn, $castlingRights)) {
    $next_status = "finished";
    if (chess_is_in_check($board, $next_turn)) {
        $winner = $color;
    }
}

$update = $conn->prepare(
    "UPDATE games
    SET board = ?, current_turn = ?, status = ?, winner = ?, castling_rights = ?
     WHERE id = ?"
);

$update->bind_param(
    "sssssi",
    $new_board,
    $next_turn,
    $next_status,
    $winner,
    $castlingRights,
    $game["id"]
);

$update->execute();

$conn->commit();

echo json_encode([
    "success" => true
]);