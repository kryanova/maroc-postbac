<?php
declare(strict_types=1);
if (PHP_SAPI !== "cli") {
    http_response_code(403);
    exit("CLI only\n");
}
require __DIR__ . "/../includes/bootstrap.php";
$autoload = __DIR__ . "/../vendor/autoload.php";
if (is_file($autoload)) {
    require $autoload;
}

function send_notification(array $job): string
{
    $data = json_decode($job["payload"], true, 512, JSON_THROW_ON_ERROR);
    if ($job["channel"] === "email") {
        if (!class_exists(\PHPMailer\PHPMailer\PHPMailer::class)) {
            throw new RuntimeException(
                "PHPMailer absent. Exécutez composer install.",
            );
        }
        $host = SMTP_HOST;
        $user = SMTP_USERNAME;
        $pass = SMTP_PASSWORD;
        if (!$host || !$user || !$pass) {
            throw new RuntimeException(
                "Configuration SMTP manquante (MPB_SMTP_HOST/USER/PASS).",
            );
        }
        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $host;
        $mail->SMTPAuth = true;
        $mail->Username = $user;
        $mail->Password = $pass;
        $mail->Port = SMTP_PORT;
        $mail->SMTPSecure =
            SMTP_ENCRYPTION === "ssl"
                ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
                : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->CharSet = "UTF-8";
        $mail->setFrom(SMTP_FROM, SMTP_FROM_NAME);
        $mail->addAddress($job["recipient"]);
        if (isset($data["subject"], $data["html"])) {
            $mail->Subject = $data["subject"];
            $mail->isHTML(true);
            $mail->Body = $data["html"];
            $mail->AltBody = strip_tags($data["html"]);
        } else {
            $template = db()
                ->query(
                    "SELECT subject,body_html FROM notification_templates WHERE template_key='application_open'",
                )
                ->fetch();
            $values = [
                "{{name}}" => e($data["name"] ?? ""),
                "{{school}}" => e($data["school"] ?? "Établissement"),
                "{{city}}" => e($data["city"] ?? ""),
                "{{deadline}}" => e($data["deadline"] ?: "À confirmer"),
                "{{requirements}}" => nl2br(e($data["requirements"] ?? "")),
                "{{url}}" => e($data["url"] ?: APP_URL . "/ecoles"),
            ];
            $mail->Subject = strtr(
                $template["subject"] ??
                    "Nouvelle ouverture des inscriptions – {{school}}",
                $values,
            );
            $mail->isHTML(true);
            $mail->Body = strtr(
                $template["body_html"] ??
                    '<p>Bonjour {{name}}, les inscriptions à {{school}} sont ouvertes. <a href="{{url}}">Consulter</a></p>',
                $values,
            );
            $mail->AltBody = strip_tags(
                str_replace(["<br>", "</p>"], "\n", $mail->Body),
            );
        }
        $mail->send();
        return "SMTP accepted";
    }
    $message =
        "Inscriptions ouvertes : " .
        ($data["school"] ?? APP_NAME) .
        " — " .
        ($data["city"] ?? "") .
        ". Limite : " .
        ($data["deadline"] ?: "à confirmer") .
        ". " .
        ($data["url"] ?: APP_URL . "/ecoles");
    $ch = curl_init();
    if ($job["channel"] === "whatsapp") {
        $token = getenv("MPB_WA_TOKEN") ?: "";
        $phoneId = getenv("MPB_WA_PHONE_NUMBER_ID") ?: "";
        $template = getenv("MPB_WA_TEMPLATE") ?: "";
        $apiVersion = getenv("MPB_WA_API_VERSION") ?: "";
        if (
            !$token ||
            !$phoneId ||
            !$template ||
            !preg_match('/^v[0-9]+\\.[0-9]+$/', $apiVersion)
        ) {
            throw new RuntimeException(
                "Configurez le token, le numéro, la version Graph et un modèle WhatsApp approuvé.",
            );
        }
        $body = [
            "messaging_product" => "whatsapp",
            "to" => $job["recipient"],
            "type" => "template",
            "template" => [
                "name" => $template,
                "language" => ["code" => getenv("MPB_WA_LANGUAGE") ?: "fr"],
                "components" => [
                    [
                        "type" => "body",
                        "parameters" => [
                            [
                                "type" => "text",
                                "text" => (string) ($data["school"] ?? ""),
                            ],
                            [
                                "type" => "text",
                                "text" => (string) ($data["city"] ?? ""),
                            ],
                            [
                                "type" => "text",
                                "text" =>
                                    (string) ($data["deadline"] ?:
                                    "à confirmer"),
                            ],
                            [
                                "type" => "text",
                                "text" =>
                                    (string) ($data["url"] ?:
                                    APP_URL . "/ecoles"),
                            ],
                        ],
                    ],
                ],
            ],
        ];
        curl_setopt_array($ch, [
            CURLOPT_URL =>
                "https://graph.facebook.com/" .
                $apiVersion .
                "/" .
                rawurlencode($phoneId) .
                "/messages",
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                "Authorization: Bearer " . $token,
                "Content-Type: application/json",
            ],
            CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
        ]);
    } else {
        $endpoint = getenv("MPB_SMS_ENDPOINT") ?: "";
        $token = getenv("MPB_SMS_TOKEN") ?: "";
        if (!$endpoint || !$token) {
            throw new RuntimeException("Passerelle SMS non configurée.");
        }
        curl_setopt_array($ch, [
            CURLOPT_URL => $endpoint,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                "Authorization: Bearer " . $token,
                "Content-Type: application/json",
            ],
            CURLOPT_POSTFIELDS => json_encode(
                ["to" => $job["recipient"], "message" => $message],
                JSON_UNESCAPED_UNICODE,
            ),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
        ]);
    }
    $response = curl_exec($ch);
    $error = curl_error($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($response === false || $status < 200 || $status >= 300) {
        throw new RuntimeException(
            "Provider HTTP " .
                $status .
                ": " .
                ($error ?: substr((string) $response, 0, 500)),
        );
    }
    return "Provider HTTP " . $status;
}

$processed = 0;
db()->exec(
    "UPDATE notification_queue SET status='pending',available_at=NOW() WHERE status='processing' AND available_at<NOW()",
);
while ($processed < 100) {
    db()->beginTransaction();
    $q = db()->query(
        "SELECT * FROM notification_queue WHERE status='pending' AND available_at<=NOW() ORDER BY id LIMIT 1 FOR UPDATE",
    );
    $job = $q->fetch();
    if (!$job) {
        db()->commit();
        break;
    }
    db()
        ->prepare(
            "UPDATE notification_queue SET status='processing',attempts=attempts+1,available_at=DATE_ADD(NOW(),INTERVAL 10 MINUTE) WHERE id=?",
        )
        ->execute([$job["id"]]);
    $job["attempts"]++;
    db()->commit();
    $status = "sent";
    $response = "";
    $error = null;
    if ($job["school_id"] !== null) {
        $prefs = db()->prepare(
            "SELECT is_active,is_verified,email_notifications,whatsapp_notifications,whatsapp_consent_at,sms_notifications,sms_consent_at FROM users WHERE id=?",
        );
        $prefs->execute([$job["user_id"]]);
        $student = $prefs->fetch();
        $allowed = $student && $student["is_active"] && $student["is_verified"];
        if ($allowed && $job["channel"] === "email") {
            $allowed = (bool) $student["email_notifications"];
        }
        if ($allowed && $job["channel"] === "whatsapp") {
            $allowed =
                (bool) $student["whatsapp_notifications"] &&
                (bool) $student["whatsapp_consent_at"];
        }
        if ($allowed && $job["channel"] === "sms") {
            $allowed =
                (bool) $student["sms_notifications"] &&
                (bool) $student["sms_consent_at"];
        }
        if (!$allowed) {
            $status = "cancelled";
            $error = "Account or channel consent is no longer active.";
        }
    }
    if ($status === "sent") {
        try {
            $response = send_notification($job);
        } catch (Throwable $e) {
            $status = "failed";
            $error = mb_substr($e->getMessage(), 0, 2000);
        }
    }
    db()->beginTransaction();
    if ($status === "sent") {
        db()
            ->prepare(
                "UPDATE notification_queue SET status='sent',sent_at=NOW(),last_error=NULL WHERE id=?",
            )
            ->execute([$job["id"]]);
    } elseif ($status === "cancelled") {
        db()
            ->prepare(
                "UPDATE notification_queue SET status='cancelled',last_error=? WHERE id=?",
            )
            ->execute([$error, $job["id"]]);
    } else {
        $retry = $job["attempts"] < 3;
        $delay = (int) (60 * 2 ** max(0, $job["attempts"] - 1));
        db()
            ->prepare(
                "UPDATE notification_queue SET status=?,available_at=DATE_ADD(NOW(), INTERVAL ? SECOND),last_error=? WHERE id=?",
            )
            ->execute([
                $retry ? "pending" : "failed",
                $delay,
                $error,
                $job["id"],
            ]);
    }
    db()
        ->prepare(
            "INSERT INTO notification_logs(queue_id,user_id,channel,recipient,status,provider_response) VALUES(?,?,?,?,?,?)",
        )
        ->execute([
            $job["id"],
            $job["user_id"],
            $job["channel"],
            $job["recipient"],
            $status,
            $status === "sent" ? $response : $error,
        ]);
    db()->commit();
    $processed++;
    fwrite(
        STDOUT,
        ($status === "sent" ? "OK" : "ERROR") .
            " #" .
            $job["id"] .
            " " .
            $job["channel"] .
            PHP_EOL,
    );
}
fwrite(STDOUT, "Traités : {$processed}" . PHP_EOL);
