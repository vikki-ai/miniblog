<?php
require_once '../db.php';
header('Content-Type: application/json');

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

try {
    // Получить все статьи (GET)
if ($method === 'GET' && $action === 'list') {
    $stmt = $pdo->query('
        SELECT a.id, a.title, a.created_at, u.username 
        FROM articles a 
        JOIN users u ON a.user_id = u.id 
        ORDER BY a.created_at DESC
    ');
    echo json_encode($stmt->fetchAll());
    exit;
}

// Получить одну статью (GET)
if ($method === 'GET' && isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    $stmt = $pdo->prepare('
        SELECT a.*, u.username 
        FROM articles a 
        JOIN users u ON a.user_id = u.id 
        WHERE a.id = ?
    ');
    $stmt->execute([$id]);
    $article = $stmt->fetch();
    if (!$article) {
        http_response_code(404);
        echo json_encode(['error' => 'Статья не найдена']);
        exit;
    }
    echo json_encode($article);
    exit;
}

// Получить статьи пользователя (GET)
if ($method === 'GET' && $action === 'my') {
    if (!isset($_SESSION['user_id'])) {
        http_response_code(401);
        echo json_encode(['error' => 'Не авторизован']);
        exit;
    }
    $stmt = $pdo->prepare('
        SELECT id, title, created_at 
        FROM articles 
        WHERE user_id = ? 
        ORDER BY created_at DESC
    ');
    $stmt->execute([$_SESSION['user_id']]);
    echo json_encode($stmt->fetchAll());
    exit;
}

// Создать статью (POST)
if ($method === 'POST') {
    if (!isset($_SESSION['user_id'])) {
        http_response_code(401);
        echo json_encode(['error' => 'Необходима авторизация']);
        exit;
    }
    $data = json_decode(file_get_contents('php://input'), true);
    $title = trim($data['title'] ?? '');
    $content = trim($data['content'] ?? '');
    if (!$title || !$content) {
        http_response_code(400);
        echo json_encode(['error' => 'Название и текст обязательны']);
        exit;
    }
    $stmt = $pdo->prepare('INSERT INTO articles (user_id, title, content) VALUES (?, ?, ?)');
    $stmt->execute([$_SESSION['user_id'], $title, $content]);
    http_response_code(201);
    echo json_encode(['success' => true, 'id' => $pdo->lastInsertId()]);
    exit;
}

// Обновить статью (PUT)
if ($method === 'PUT') {
    if (!isset($_SESSION['user_id'])) {
        http_response_code(401);
        echo json_encode(['error' => 'Необходима авторизация']);
        exit;
    }
    $id = (int)($_GET['id'] ?? 0);
    $data = json_decode(file_get_contents('php://input'), true);
    $title = trim($data['title'] ?? '');
    $content = trim($data['content'] ?? '');
    
    // Проверка, что статья принадлежит пользователю
    $stmt = $pdo->prepare('SELECT user_id FROM articles WHERE id = ?');
    $stmt->execute([$id]);
    $article = $stmt->fetch();
    if (!$article) {
        http_response_code(404);
        echo json_encode(['error' => 'Статья не найдена']);
        exit;
    }
    if ($article['user_id'] !== $_SESSION['user_id']) {
        http_response_code(403);
        echo json_encode(['error' => 'Нельзя редактировать чужую статью']);
        exit;
    }
    if (!$title || !$content) {
        http_response_code(400);
        echo json_encode(['error' => 'Название и текст обязательны']);
        exit;
    }
    $stmt = $pdo->prepare('UPDATE articles SET title = ?, content = ? WHERE id = ?');
    $stmt->execute([$title, $content, $id]);
    echo json_encode(['success' => true]);
    exit;
}

// Удалить статью (DELETE)
if ($method === 'DELETE') {
    if (!isset($_SESSION['user_id'])) {
        http_response_code(401);
        echo json_encode(['error' => 'Необходима авторизация']);
        exit;
    }
    $id = (int)($_GET['id'] ?? 0);
    
    // Проверка, что статья принадлежит пользователю
    $stmt = $pdo->prepare('SELECT user_id FROM articles WHERE id = ?');
    $stmt->execute([$id]);
    $article = $stmt->fetch();
    if (!$article) {
        http_response_code(404);
        echo json_encode(['error' => 'Статья не найдена']);
        exit;
    }
    if ($article['user_id'] !== $_SESSION['user_id']) {
        http_response_code(403);
        echo json_encode(['error' => 'Нельзя удалить чужую статью']);
        exit;
    }
    $stmt = $pdo->prepare('DELETE FROM articles WHERE id = ?');
    $stmt->execute([$id]);
    echo json_encode(['success' => true]);
    exit;
}

// Проверка авторизации (GET)
if ($method === 'GET' && $action === 'check') {
    if (isset($_SESSION['user_id'])) {
        echo json_encode([
            'authenticated' => true, 
            'user_id' => $_SESSION['user_id'], 
            'username' => $_SESSION['username']
        ]);
    } else {
        echo json_encode(['authenticated' => false]);
    }
    exit;
}

http_response_code(400);
echo json_encode(['error' => 'Неизвестный запрос']);
}
catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Ошибка базы данных: ' . $e->getMessage()]);
}
catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Ошибка сервера: ' . $e->getMessage()]);
}