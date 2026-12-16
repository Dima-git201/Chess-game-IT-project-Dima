<?php

function chess_piece_color($piece)
{
    return is_string($piece) && strlen($piece) === 2
        ? $piece[0]
        : null;
}

function chess_find_king($board, $color)
{
    for ($row = 0; $row < 8; $row++) {
        for ($col = 0; $col < 8; $col++) {
            if ($board[$row][$col] === $color . "k") {
                return [$row, $col];
            }
        }
    }

    return null;
}

function chess_is_square_attacked($board, $targetRow, $targetCol, $attackerColor)
{
    $pawnDirection = $attackerColor === "w" ? 1 : -1;
    $pawnRow = $targetRow + $pawnDirection;

    foreach ([-1, 1] as $colOffset) {
        $pawnCol = $targetCol + $colOffset;
        if (
            $pawnRow >= 0 && $pawnRow < 8 &&
            $pawnCol >= 0 && $pawnCol < 8 &&
            $board[$pawnRow][$pawnCol] === $attackerColor . "p"
        ) {
            return true;
        }
    }

    $knightOffsets = [
        [-2, -1], [-2, 1], [-1, -2], [-1, 2],
        [1, -2], [1, 2], [2, -1], [2, 1]
    ];

    foreach ($knightOffsets as [$rowOffset, $colOffset]) {
        $row = $targetRow + $rowOffset;
        $col = $targetCol + $colOffset;
        if (
            $row >= 0 && $row < 8 && $col >= 0 && $col < 8 &&
            $board[$row][$col] === $attackerColor . "n"
        ) {
            return true;
        }
    }

    $directions = [
        [-1, -1], [-1, 0], [-1, 1], [0, -1],
        [0, 1], [1, -1], [1, 0], [1, 1]
    ];

    foreach ($directions as [$rowStep, $colStep]) {
        $row = $targetRow + $rowStep;
        $col = $targetCol + $colStep;
        $distance = 1;

        while ($row >= 0 && $row < 8 && $col >= 0 && $col < 8) {
            $piece = $board[$row][$col];
            if ($piece !== null) {
                if (chess_piece_color($piece) === $attackerColor) {
                    $type = $piece[1];
                    if (
                        $distance === 1 && $type === "k" ||
                        ($rowStep === 0 || $colStep === 0) && in_array($type, ["r", "q"], true) ||
                        $rowStep !== 0 && $colStep !== 0 && in_array($type, ["b", "q"], true)
                    ) {
                        return true;
                    }
                }

                break;
            }

            $row += $rowStep;
            $col += $colStep;
            $distance++;
        }
    }

    return false;
}

function chess_is_in_check($board, $color)
{
    $king = chess_find_king($board, $color);
    if ($king === null) {
        return true;
    }

    $opponent = $color === "w" ? "b" : "w";
    return chess_is_square_attacked($board, $king[0], $king[1], $opponent);
}

function chess_get_legal_moves($board, $fromRow, $fromCol, $color, $castlingRights = "")
{
    if (
        !is_array($board) || count($board) !== 8 ||
        $fromRow < 0 || $fromRow > 7 || $fromCol < 0 || $fromCol > 7
    ) {
        return [];
    }

    $piece = $board[$fromRow][$fromCol] ?? null;
    if (chess_piece_color($piece) !== $color) {
        return [];
    }

    $type = $piece[1];
    $candidates = [];
    $addCandidate = function ($row, $col) use (&$candidates, $board, $color) {
        if ($row < 0 || $row > 7 || $col < 0 || $col > 7) {
            return false;
        }

        $target = $board[$row][$col];
        if ($target !== null && chess_piece_color($target) === $color) {
            return false;
        }
        if ($target !== null && $target[1] === "k") {
            return false;
        }

        $candidates[] = [$row, $col];
        return $target === null;
    };

    if ($type === "p") {
        $direction = $color === "w" ? -1 : 1;
        $startRow = $color === "w" ? 6 : 1;
        $nextRow = $fromRow + $direction;

        if ($nextRow >= 0 && $nextRow < 8 && $board[$nextRow][$fromCol] === null) {
            $candidates[] = [$nextRow, $fromCol];
            $doubleRow = $fromRow + 2 * $direction;
            if ($fromRow === $startRow && $board[$doubleRow][$fromCol] === null) {
                $candidates[] = [$doubleRow, $fromCol];
            }
        }

        foreach ([-1, 1] as $colOffset) {
            $targetCol = $fromCol + $colOffset;
            if ($targetCol < 0 || $targetCol > 7 || $nextRow < 0 || $nextRow > 7) {
                continue;
            }
            $target = $board[$nextRow][$targetCol];
            if (
                $target !== null && chess_piece_color($target) !== $color &&
                $target[1] !== "k"
            ) {
                $candidates[] = [$nextRow, $targetCol];
            }
        }
    } elseif ($type === "n") {
        foreach ([[-2, -1], [-2, 1], [-1, -2], [-1, 2], [1, -2], [1, 2], [2, -1], [2, 1]] as [$rowOffset, $colOffset]) {
            $addCandidate($fromRow + $rowOffset, $fromCol + $colOffset);
        }
    } elseif (in_array($type, ["b", "r", "q"], true)) {
        $directions = [];
        if ($type !== "r") {
            $directions = array_merge($directions, [[-1, -1], [-1, 1], [1, -1], [1, 1]]);
        }
        if ($type !== "b") {
            $directions = array_merge($directions, [[-1, 0], [1, 0], [0, -1], [0, 1]]);
        }

        foreach ($directions as [$rowStep, $colStep]) {
            $row = $fromRow + $rowStep;
            $col = $fromCol + $colStep;
            while ($row >= 0 && $row < 8 && $col >= 0 && $col < 8) {
                $canContinue = $addCandidate($row, $col);
                if (!$canContinue) {
                    break;
                }
                $row += $rowStep;
                $col += $colStep;
            }
        }
    } elseif ($type === "k") {
        foreach ([-1, 0, 1] as $rowOffset) {
            foreach ([-1, 0, 1] as $colOffset) {
                if ($rowOffset !== 0 || $colOffset !== 0) {
                    $addCandidate($fromRow + $rowOffset, $fromCol + $colOffset);
                }
            }
        }

        $homeRow = $color === "w" ? 7 : 0;
        $opponent = $color === "w" ? "b" : "w";
        if (
            $fromRow === $homeRow && $fromCol === 4 &&
            !chess_is_in_check($board, $color)
        ) {
            $kingSideRight = $color === "w" ? "K" : "k";
            if (
                strpos($castlingRights, $kingSideRight) !== false &&
                $board[$homeRow][7] === $color . "r" &&
                $board[$homeRow][5] === null &&
                $board[$homeRow][6] === null &&
                !chess_is_square_attacked($board, $homeRow, 5, $opponent) &&
                !chess_is_square_attacked($board, $homeRow, 6, $opponent)
            ) {
                $candidates[] = [$homeRow, 6];
            }

            $queenSideRight = $color === "w" ? "Q" : "q";
            if (
                strpos($castlingRights, $queenSideRight) !== false &&
                $board[$homeRow][0] === $color . "r" &&
                $board[$homeRow][1] === null &&
                $board[$homeRow][2] === null &&
                $board[$homeRow][3] === null &&
                !chess_is_square_attacked($board, $homeRow, 3, $opponent) &&
                !chess_is_square_attacked($board, $homeRow, 2, $opponent)
            ) {
                $candidates[] = [$homeRow, 2];
            }
        }
    }

    $legalMoves = [];
    foreach ($candidates as [$toRow, $toCol]) {
        $nextBoard = $board;
        $nextBoard[$toRow][$toCol] = $piece;
        $nextBoard[$fromRow][$fromCol] = null;

        if (!chess_is_in_check($nextBoard, $color)) {
            $legalMoves[] = [$toRow, $toCol];
        }
    }

    return $legalMoves;
}

function chess_has_legal_move($board, $color, $castlingRights = "")
{
    for ($row = 0; $row < 8; $row++) {
        for ($col = 0; $col < 8; $col++) {
            if (chess_piece_color($board[$row][$col]) === $color) {
                if (chess_get_legal_moves($board, $row, $col, $color, $castlingRights) !== []) {
                    return true;
                }
            }
        }
    }

    return false;
}
