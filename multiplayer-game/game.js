const boardElement = document.getElementById("chessboard");
const statusElement = document.getElementById("game-status");

let selectedSquare = null;
let currentBoard = null;
let currentTurn = null;

const pieceSymbols = {
    wp: "♙",
    wr: "♖",
    wn: "♘",
    wb: "♗",
    wq: "♕",
    wk: "♔",

    bp: "♟",
    br: "♜",
    bn: "♞",
    bb: "♝",
    bq: "♛",
    bk: "♚"
};

function drawBoard(board) {

    boardElement.innerHTML = "";

    for (let row = 0; row < 8; row++) {

        for (let col = 0; col < 8; col++) {

            const square = document.createElement("button");

            square.className = "square";

            if ((row + col) % 2 === 0) {
                square.classList.add("light");
            } else {
                square.classList.add("dark");
            }

            const piece = board[row][col];

            if (piece !== null) {
                square.textContent = pieceSymbols[piece];
            }

            square.addEventListener("click", () => {
                selectSquare(row, col);
            });

            boardElement.appendChild(square);
        }
    }
}

function selectSquare(row, col) {

    const piece = currentBoard[row][col];

    if (selectedSquare === null) {

        if (piece === null) {
            return;
        }

        if (!piece.startsWith(window.PLAYER_COLOR)) {
            return;
        }

        selectedSquare = { row, col };

        statusElement.textContent =
            "Фигура выбрана. Выберите клетку назначения.";

        return;
    }

    const from = selectedSquare;

    const to = { row, col };

    selectedSquare = null;

    sendMove(from, to);
}

async function loadGame() {

    try {

        const response = await fetch(
            "get_game.php?room=" +
            encodeURIComponent(window.GAME_ROOM)
        );

        const data = await response.json();

        if (!data.success) {
            statusElement.textContent = data.error;
            return;
        }

        currentBoard = data.board;
        currentTurn = data.current_turn;

        drawBoard(currentBoard);

        if (data.status === "waiting") {
            statusElement.textContent =
                "Ожидание второго игрока...";
        } else if (data.status === "finished") {
            statusElement.textContent =
                "Игра завершена.";
        } else if (currentTurn === window.PLAYER_COLOR) {
            statusElement.textContent =
                "Ваш ход.";
        } else {
            statusElement.textContent =
                "Ход противника.";
        }

    } catch (error) {

        statusElement.textContent =
            "Ошибка соединения с сервером.";

    }
}

async function sendMove(from, to) {

    const response = await fetch("move.php", {
        method: "POST",

        headers: {
            "Content-Type": "application/json"
        },

        body: JSON.stringify({
            room: window.GAME_ROOM,
            from: from,
            to: to
        })
    });

    const data = await response.json();

    if (!data.success) {
        statusElement.textContent = data.error;
        return;
    }

    await loadGame();
}

loadGame();

setInterval(loadGame, 1000);