<?php
declare(strict_types=1);

require_once __DIR__ . "/../vendor/autoload.php";

function mpb_configure_mailer(
    \PHPMailer\PHPMailer\PHPMailer $mail,
): \PHPMailer\PHPMailer\PHPMailer {
    if (!SMTP_HOST || !SMTP_USERNAME || !SMTP_PASSWORD) {
        throw new RuntimeException("La configuration SMTP est incomplète.");
    }

    $mail->isSMTP();
    $mail->Host = SMTP_HOST;
    $connectHost = gethostbyname(SMTP_HOST);
    if ($connectHost !== SMTP_HOST) {
        $mail->Host = $connectHost;
        $mail->SMTPOptions = [
            "ssl" => [
                "peer_name" => SMTP_HOST,
                "SNI_enabled" => true,
            ],
        ];
    }
    $mail->SMTPAuth = true;
    $mail->Username = SMTP_USERNAME;
    $mail->Password = SMTP_PASSWORD;
    $mail->Port = SMTP_PORT;
    $mail->SMTPSecure =
        SMTP_ENCRYPTION === "ssl"
            ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
            : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Timeout = 20;
    $mail->CharSet = "UTF-8";
    $mail->setFrom(SMTP_FROM, SMTP_FROM_NAME);

    return $mail;
}

function mpb_send_email(string $recipient, string $subject, string $html): void
{
    $mail = mpb_configure_mailer(new \PHPMailer\PHPMailer\PHPMailer(true));
    $mail->addAddress($recipient);
    $mail->isHTML(true);
    $mail->Subject = $subject;
    $mail->Body = $html;
    $mail->AltBody = strip_tags(
        str_replace(["<br>", "<br/>", "</p>"], "\n", $html),
    );
    $mail->send();
}

function mpb_branded_email(
    string $eyebrow,
    string $title,
    string $bodyHtml,
    string $buttonLabel,
    string $buttonUrl,
): string {
    $safeTitle = e($title);
    $safeEyebrow = e($eyebrow);
    $safeButton = e($buttonLabel);
    $safeUrl = e($buttonUrl);

    return '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head>' .
        '<body style="margin:0;background:#f2f5fa;font-family:Arial,Helvetica,sans-serif;color:#17233b">' .
        '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f2f5fa;padding:32px 12px"><tr><td align="center">' .
        '<table role="presentation" width="600" cellspacing="0" cellpadding="0" style="max-width:600px;width:100%;background:#fff;border-radius:18px;overflow:hidden">' .
        '<tr><td style="background:#102b55;padding:28px 36px;color:#fff"><div style="font-size:13px;letter-spacing:1px;text-transform:uppercase;color:#b9d7ff">Maroc Post-Bac</div>' .
        '<div style="font-size:13px;margin-top:18px;color:#d4e4ff">' .
        $safeEyebrow .
        '</div><h1 style="font-size:26px;line-height:1.25;margin:8px 0 0;color:#fff">' .
        $safeTitle .
        "</h1></td></tr>" .
        '<tr><td style="padding:32px 36px;font-size:16px;line-height:1.7">' .
        $bodyHtml .
        '<p style="margin:28px 0"><a href="' .
        $safeUrl .
        '" style="display:inline-block;background:#1769d2;color:#fff;text-decoration:none;font-weight:bold;padding:13px 22px;border-radius:9px">' .
        $safeButton .
        "</a></p>" .
        '<p style="font-size:13px;color:#63718a">Si le bouton ne fonctionne pas, copiez ce lien dans votre navigateur :<br><a href="' .
        $safeUrl .
        '" style="color:#1769d2;word-break:break-all">' .
        $safeUrl .
        "</a></p>" .
        '</td></tr><tr><td style="padding:20px 36px;background:#f7f9fc;color:#718096;font-size:12px">Cet e-mail a été envoyé automatiquement par Maroc Post-Bac. Merci de ne pas y répondre.</td></tr>' .
        "</table></td></tr></table></body></html>";
}

function mpb_welcome_email(string $name): array
{
    $safeName = e($name);
    $url = APP_URL . "/dashboard.php";
    return [
        "subject" => "Bienvenue sur Maroc Post-Bac, " . $name . " !",
        "html" => mpb_branded_email(
            "Votre adresse est confirmée",
            "Bienvenue dans votre espace étudiant !",
            "<p>Bonjour <strong>" .
                $safeName .
                '</strong>,</p><p>Bienvenue sur Maroc Post-Bac ! Merci d’avoir choisi notre plateforme pour vous accompagner dans votre orientation post-bac.</p><p>Votre adresse e-mail est vérifiée et votre compte est prêt. Vous pouvez explorer les établissements, enregistrer vos favoris et suivre les informations d’admission depuis votre espace étudiant.</p><p>Une question ? Écrivez-nous à <a href="mailto:contact@kryanovadev.com">contact@kryanovadev.com</a>.</p><p>À bientôt,<br>L’équipe Maroc Post-Bac</p>',
            "Découvrir mon espace",
            $url,
        ),
    ];
}
