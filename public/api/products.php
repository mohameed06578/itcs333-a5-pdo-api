<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/db.php';

header('Content-Type: application/json');

function respond(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

function readProduct(): array
{
    $body = json_decode(file_get_contents('php://input'));
    if (!is_object($body)) {
        respond(422, ['error' => 'validation', 'fields' => ['body' => 'Expected a JSON object.']]);
    }

    $name = is_string($body->name ?? null) ? trim($body->name) : '';
    $price = $body->price ?? null;
    $stock = property_exists($body, 'stock') ? $body->stock : 0;
    $fields = [];

    if (!preg_match('/^.{1,100}$/usD', $name)) {
        $fields['name'] = 'Enter a name between 1 and 100 characters.';
    }
    if ((!is_int($price) && !is_float($price)) || !is_finite($price) || $price < 0) {
        $fields['price'] = 'Enter a nonnegative number.';
    }
    if (!is_int($stock) || $stock < 0) {
        $fields['stock'] = 'Enter a nonnegative integer.';
    }
    if ($fields) {
        respond(422, ['error' => 'validation', 'fields' => $fields]);
    }

    return ['name' => $name, 'price' => $price, 'stock' => $stock];
}

$pdo = db();
$method = $_SERVER['REQUEST_METHOD'];
$columns = 'SELECT id, name, price, stock FROM products';

if ($method === 'GET' && !isset($_GET['id'])) {
    $list = $pdo->prepare($columns . ' ORDER BY id');
    $list->execute();
    respond(200, $list->fetchAll());
}

if (!in_array($method, ['GET', 'POST', 'PUT', 'DELETE'], true)) {
    header('Allow: GET, POST, PUT, DELETE');
    respond(405, ['error' => 'method not allowed']);
}

if ($method !== 'POST') {
    $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
        respond(404, ['error' => 'not found']);
    }
}

if ($method === 'DELETE') {
    $delete = $pdo->prepare('DELETE FROM products WHERE id = ?');
    $delete->execute([$id]);

    if ($delete->rowCount() === 0) {
        respond(404, ['error' => 'not found']);
    }
    respond(200, ['deleted' => true]);
}

if ($method === 'POST' || $method === 'PUT') {
    $product = readProduct();
    $pdo->beginTransaction();

    if ($method === 'POST') {
        $insert = $pdo->prepare('INSERT INTO products (name, price, stock) VALUES (:name, :price, :stock)');
        $insert->execute($product);
        $id = (int) $pdo->lastInsertId();
    } else {
        $update = $pdo->prepare('UPDATE products SET name = :name, price = :price, stock = :stock WHERE id = :id');
        $update->execute($product + ['id' => $id]);
    }
}

$get = $pdo->prepare($columns . ' WHERE id = ?');
$get->execute([$id]);
$row = $get->fetch();
$get->closeCursor();

if ($pdo->inTransaction()) {
    $pdo->commit();
}
if ($row === false) {
    respond(404, ['error' => 'not found']);
}

respond($method === 'POST' ? 201 : 200, $row);