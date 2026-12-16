const boardElement = document.getElementById("chessboard");
const statusElement = document.getElementById("game-status");
const rankLabelsElement = document.getElementById("rank-labels");
const fileLabelsElement = document.getElementById("file-labels");
const rematchButton = document.getElementById("rematch-button");
const boardWrapElement = document.querySelector(".board-and-files");
const musicElement = document.getElementById("background-music");
const musicToggle = document.getElementById("music-toggle");
const musicVolume = document.getElementById("music-volume");

let selectedSquare = null;
let legalMoves = [];
let tacticalArrows = [];
let arrowGestureStart = null;
let suppressNextClick = false;
let currentBoard = null;
let currentTurn = null;
let gameStatus = "waiting";
let isInCheck = false;
let winner = null;
let loadingGame = false;
let lastBoardSnapshot = null;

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

function sameSquare(first, second) {
	return first && second && first.row === second.row && first.col === second.col;
}

function drawBoard(animatedMoves = []) {
	boardElement.innerHTML = "";
	rankLabelsElement.innerHTML = "";
	fileLabelsElement.innerHTML = "";

	const isFlipped = window.PLAYER_COLOR === "b";
	for (let displayRow = 0; displayRow < 8; displayRow++) {
		const rankLabel = document.createElement("span");
		rankLabel.textContent = String(isFlipped ? displayRow + 1 : 8 - displayRow);
		rankLabelsElement.appendChild(rankLabel);

		for (let displayCol = 0; displayCol < 8; displayCol++) {
			const row = isFlipped ? 7 - displayRow : displayRow;
			const col = isFlipped ? 7 - displayCol : displayCol;
			const square = document.createElement("button");
			const position = { row, col };
			const piece = currentBoard[row][col];
			const isLegalDestination = legalMoves.some(move => move[0] === row && move[1] === col);
			let pieceShell = null;

			square.type = "button";
			square.className = `square ${(row + col) % 2 === 0 ? "light" : "dark"}`;
			square.dataset.row = String(row);
			square.dataset.col = String(col);

			if (sameSquare(selectedSquare, position)) {
				square.classList.add("selected");
			}
			if (isLegalDestination) {
				square.classList.add(piece === null ? "legal-move" : "legal-capture");
			}
			if (isInCheck && piece === `${currentTurn}k`) {
				square.classList.add("in-check");
			}

			if (piece !== null) {
				pieceShell = document.createElement("span");
				pieceShell.className = `piece-shell piece-glyph ${piece[0] === "w" ? "white-piece" : "black-piece"}`;
				pieceShell.textContent = pieceSymbols[piece] || "";
				square.appendChild(pieceShell);
				square.setAttribute("aria-label", `Клетка ${row + 1}, ${col + 1}, фигура`);
			} else {
				square.setAttribute("aria-label", `Клетка ${row + 1}, ${col + 1}`);
			}

			square.addEventListener("click", () => selectSquare(row, col));
			boardElement.appendChild(square);

			const move = animatedMoves.find(candidate => sameSquare(candidate.to, position));
			if (
				move && piece === move.piece && pieceShell &&
				!window.matchMedia("(prefers-reduced-motion: reduce)").matches
			) {
				const fromDisplayRow = isFlipped ? 7 - move.from.row : move.from.row;
				const fromDisplayCol = isFlipped ? 7 - move.from.col : move.from.col;
				const toDisplayRow = isFlipped ? 7 - row : row;
				const toDisplayCol = isFlipped ? 7 - col : col;
				const rowOffset = (fromDisplayRow - toDisplayRow) * 100;
				const colOffset = (fromDisplayCol - toDisplayCol) * 100;
				pieceShell.animate([
					{ transform: `translate(${colOffset}%, ${rowOffset}%) scale(0.94)` },
					{ transform: "translate(0, 0) scale(1)" }
				], {
					duration: 260,
					easing: "cubic-bezier(0.2, 0.75, 0.25, 1)"
				});
			}
		}

	}

	for (let displayCol = 0; displayCol < 8; displayCol++) {
		const fileLabel = document.createElement("span");
		fileLabel.textContent = String.fromCharCode(
			isFlipped ? 104 - displayCol : 97 + displayCol
		);
		fileLabelsElement.appendChild(fileLabel);
	}

	renderTacticalArrows();
}

function findPieceMoves(previousBoard, nextBoard) {
	if (!previousBoard) {
		return [];
	}

	const origins = [];
	const destinations = [];
	for (let row = 0; row < 8; row++) {
		for (let col = 0; col < 8; col++) {
			const previousPiece = previousBoard[row][col];
			const nextPiece = nextBoard[row][col];
			if (previousPiece !== null && previousPiece !== nextPiece) {
				origins.push({ row, col, piece: previousPiece });
			}
			if (nextPiece !== null && nextPiece !== previousPiece) {
				destinations.push({ row, col, piece: nextPiece });
			}
		}
	}

	const moves = [];
	for (const origin of origins) {
		let destinationIndex = destinations.findIndex(destination =>
			destination.piece === origin.piece
		);
		if (destinationIndex < 0 && origin.piece[1] === "p") {
			destinationIndex = destinations.findIndex(destination =>
				destination.piece[0] === origin.piece[0] &&
				destination.row === (origin.piece[0] === "w" ? 0 : 7)
			);
		}
		if (destinationIndex >= 0) {
			const [destination] = destinations.splice(destinationIndex, 1);
			moves.push({
				from: { row: origin.row, col: origin.col },
				to: { row: destination.row, col: destination.col },
				piece: destination.piece
			});
		}
	}

	return moves;
}

function updateStatus() {
	if (gameStatus === "waiting") {
		statusElement.textContent = "Ожидание второго игрока...";
	} else if (gameStatus === "finished") {
		statusElement.textContent = winner === null
			? "Пат. Ничья."
			: winner === window.PLAYER_COLOR
				? "Мат. Вы победили!"
				: "Мат. Победил соперник.";
	} else if (currentTurn === window.PLAYER_COLOR) {
		statusElement.textContent = isInCheck ? "Шах! Ваш ход." : "Ваш ход.";
	} else {
		statusElement.textContent = isInCheck ? "Шах! Ход противника." : "Ход противника.";
	}
}

function renderTacticalArrows() {
	boardWrapElement.querySelector(".tactical-arrows")?.remove();
	const svg = document.createElementNS("http://www.w3.org/2000/svg", "svg");
	svg.classList.add("tactical-arrows");
	svg.setAttribute("viewBox", "0 0 8 8");
	svg.setAttribute("preserveAspectRatio", "none");
	svg.setAttribute("aria-hidden", "true");

	const definitions = document.createElementNS("http://www.w3.org/2000/svg", "defs");
	const marker = document.createElementNS("http://www.w3.org/2000/svg", "marker");
	marker.setAttribute("id", "tactical-arrow-head");
	marker.setAttribute("markerWidth", "5");
	marker.setAttribute("markerHeight", "5");
	marker.setAttribute("refX", "4");
	marker.setAttribute("refY", "2.5");
	marker.setAttribute("orient", "auto");
	marker.setAttribute("markerUnits", "strokeWidth");
	const head = document.createElementNS("http://www.w3.org/2000/svg", "path");
	head.setAttribute("d", "M0,0 L5,2.5 L0,5 Z");
	head.setAttribute("fill", "#38a96b");
	marker.appendChild(head);
	definitions.appendChild(marker);
	svg.appendChild(definitions);

	for (const arrow of tacticalArrows) {
		const isFlipped = window.PLAYER_COLOR === "b";
		const line = document.createElementNS("http://www.w3.org/2000/svg", "line");
		line.setAttribute("x1", String((isFlipped ? 7 - arrow.from.col : arrow.from.col) + 0.5));
		line.setAttribute("y1", String((isFlipped ? 7 - arrow.from.row : arrow.from.row) + 0.5));
		line.setAttribute("x2", String((isFlipped ? 7 - arrow.to.col : arrow.to.col) + 0.5));
		line.setAttribute("y2", String((isFlipped ? 7 - arrow.to.row : arrow.to.row) + 0.5));
		line.setAttribute("marker-end", "url(#tactical-arrow-head)");
		svg.appendChild(line);
	}

	boardWrapElement.appendChild(svg);
}

function getSquareFromTarget(target) {
	const square = target instanceof Element ? target.closest(".square") : null;
	if (!square || !boardElement.contains(square)) {
		return null;
	}
	return {
		row: Number(square.dataset.row),
		col: Number(square.dataset.col)
	};
}

function sameArrow(arrow, from, to) {
	return sameSquare(arrow.from, from) && sameSquare(arrow.to, to);
}

boardElement.addEventListener("pointerdown", event => {
	if (event.button !== 2 && !(event.button === 0 && event.shiftKey)) {
		return;
	}
	const square = getSquareFromTarget(event.target);
	if (!square) {
		return;
	}
	event.preventDefault();
	arrowGestureStart = square;
	suppressNextClick = event.button === 0;
});

document.addEventListener("pointerup", event => {
	if (!arrowGestureStart) {
		return;
	}
	const destination = getSquareFromTarget(event.target);
	if (destination) {
		const existingIndex = tacticalArrows.findIndex(arrow =>
			sameArrow(arrow, arrowGestureStart, destination)
		);
		if (existingIndex >= 0) {
			tacticalArrows.splice(existingIndex, 1);
		} else if (!sameSquare(arrowGestureStart, destination)) {
			tacticalArrows.push({ from: arrowGestureStart, to: destination });
		}
		drawBoard();
	}
	arrowGestureStart = null;
});

boardElement.addEventListener("contextmenu", event => event.preventDefault());
boardElement.addEventListener("click", event => {
	if (suppressNextClick) {
		event.preventDefault();
		event.stopImmediatePropagation();
		suppressNextClick = false;
	}
}, true);

async function selectSquare(row, col) {
	if (gameStatus !== "playing" || currentTurn !== window.PLAYER_COLOR) {
		return;
	}

	const target = { row, col };
	const piece = currentBoard[row][col];

	if (selectedSquare !== null && legalMoves.some(move => move[0] === row && move[1] === col)) {
		const from = selectedSquare;
		selectedSquare = null;
		legalMoves = [];
		drawBoard();
		await sendMove(from, target);
		return;
	}

	if (piece !== null && piece.startsWith(window.PLAYER_COLOR)) {
		if (sameSquare(selectedSquare, target)) {
			selectedSquare = null;
			legalMoves = [];
			updateStatus();
			drawBoard();
			return;
		}

		selectedSquare = target;
		legalMoves = [];
		drawBoard();

		try {
			const query = new URLSearchParams({
				room: window.GAME_ROOM,
				row: String(row),
				col: String(col)
			});
			const response = await fetch(`legal_moves.php?${query}`);
			const data = await response.json();

			if (!data.success) {
				statusElement.textContent = data.error;
				return;
			}

			if (sameSquare(selectedSquare, target)) {
				legalMoves = data.moves;
				drawBoard();
			}
		} catch (error) {
			statusElement.textContent = "Не удалось загрузить доступные ходы.";
		}
		return;
	}

	selectedSquare = null;
	legalMoves = [];
	drawBoard();
}

async function loadGame() {
	if (loadingGame) {
		return;
	}
	loadingGame = true;

	try {
		const response = await fetch(
			`get_game.php?room=${encodeURIComponent(window.GAME_ROOM)}`
		);
		const data = await response.json();

		if (!data.success) {
			statusElement.textContent = data.error;
			return;
		}

		const boardSnapshot = JSON.stringify(data.board);
		const boardChanged = boardSnapshot !== lastBoardSnapshot;
		const turnChanged = currentTurn !== data.current_turn;
		const statusChanged = gameStatus !== data.status;
		const animatedMoves = boardChanged
			? findPieceMoves(currentBoard, data.board)
			: [];
		if (boardChanged) {
			tacticalArrows = [];
		}
		currentBoard = data.board;
		currentTurn = data.current_turn;
		gameStatus = data.status;
		isInCheck = data.in_check;
		winner = data.winner;
		lastBoardSnapshot = boardSnapshot;
			if (gameStatus === "finished" && data.rematch.room) {
				window.location.href = `game.php?room=${encodeURIComponent(data.rematch.room)}`;
				return;
			}

			rematchButton.hidden = gameStatus !== "finished";
			if (gameStatus === "finished" && data.rematch.requested) {
				rematchButton.textContent = data.rematch.opponent_requested
					? "Реванш начинается..."
					: "Ждём соперника...";
				rematchButton.disabled = true;
			} else {
				rematchButton.textContent = "♟ Реванш";
				rematchButton.disabled = false;
			}

		if (boardChanged || turnChanged || gameStatus !== "playing" || currentTurn !== window.PLAYER_COLOR) {
			selectedSquare = null;
			legalMoves = [];
		}

		if (boardChanged || turnChanged || statusChanged) {
			drawBoard(animatedMoves);
		}
		updateStatus();
	} catch (error) {
		statusElement.textContent = "Ошибка соединения с сервером.";
	} finally {
		loadingGame = false;
	}
}

async function requestRematch() {
	rematchButton.disabled = true;
	rematchButton.textContent = "Отправляем вызов...";
	try {
		const response = await fetch("rematch.php", {
			method: "POST",
			headers: { "Content-Type": "application/json" },
			body: JSON.stringify({ room: window.GAME_ROOM })
		});
		const data = await response.json();
		if (!data.success) {
			statusElement.textContent = data.error;
			rematchButton.disabled = false;
			return;
		}
		if (data.ready) {
			window.location.href = `game.php?room=${encodeURIComponent(data.room)}`;
			return;
		}
		rematchButton.textContent = "Ждём соперника...";
	} catch (error) {
		statusElement.textContent = "Не удалось отправить вызов на реванш.";
		rematchButton.disabled = false;
	}
}

rematchButton.addEventListener("click", requestRematch);

musicElement.volume = Number(musicVolume.value) / 100;
musicVolume.addEventListener("input", () => {
	musicElement.volume = Number(musicVolume.value) / 100;
});

musicElement.addEventListener("playing", () => {
	musicToggle.textContent = "Ⅱ";
	musicToggle.setAttribute("aria-label", "Выключить музыку");
	musicToggle.title = "Выключить музыку";
});

musicElement.addEventListener("pause", () => {
	musicToggle.textContent = "▶";
	musicToggle.setAttribute("aria-label", "Включить музыку");
	musicToggle.title = "Включить музыку";
});

musicElement.addEventListener("error", () => {
	musicToggle.disabled = true;
});

musicToggle.addEventListener("click", async () => {
	if (!musicElement.paused) {
		musicElement.pause();
		return;
	}

	try {
		await musicElement.play();
	} catch (error) {
		musicToggle.disabled = true;
	}
});

async function sendMove(from, to) {
	try {
		const response = await fetch("move.php", {
			method: "POST",
			headers: { "Content-Type": "application/json" },
			body: JSON.stringify({
				room: window.GAME_ROOM,
				from,
				to
			})
		});
		const data = await response.json();

		if (!data.success) {
			statusElement.textContent = data.error;
		}

		await loadGame();
	} catch (error) {
		statusElement.textContent = "Ошибка отправки хода.";
	}
}

loadGame();
setInterval(loadGame, 1000);
