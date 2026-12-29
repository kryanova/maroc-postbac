<?php
declare(strict_types=1);
if (PHP_SAPI !== "cli") {
    http_response_code(403);
    exit("CLI only\n");
}
require __DIR__ . "/../includes/bootstrap.php";
if ($argc < 3) {
    fwrite(
        STDERR,
        "Usage: php database/create_admin.php \"Nom complet\" admin@example.com\n",
    );
    exit(2);
}
[, $name, $email] = $argv;
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Adresse e-mail invalide.\n");
    exit(2);
}
fwrite(STDOUT, "Mot de passe administrateur (12 caractères minimum) : ");
$password = trim((string) fgets(STDIN));
if (strlen($password) < 12 || strlen($password) > 72) {
    fwrite(STDERR, "Mot de passe hors limite (12 à 72 octets).\n");
    exit(2);
}
$stmt = db()->prepare(
    "INSERT INTO admins(full_name,email,password_hash) VALUES(?,?,?)",
);
$stmt->execute([
    $name,
    strtolower($email),
    password_hash($password, PASSWORD_DEFAULT),
]);
fwrite(STDOUT, "Administrateur créé : {$email}\n");
