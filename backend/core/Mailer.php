<?php
class Mailer {
    public static function envoyerCode(string $email, string $code): bool {
        if (Env::get('MAIL_ENABLED', '0') !== '1') return false;
        $expediteur = Env::get('MAIL_FROM', 'no-reply@localhost');
        $sujet = 'Votre code de réinitialisation GestionNotes';
        $message = "Votre code de réinitialisation est : $code\r\n"
                 . "Il est valable 10 minutes. Si vous n'êtes pas à l'origine de cette demande, ignorez cet e-mail.";
        $entetes = "From: $expediteur\r\nContent-Type: text/plain; charset=UTF-8\r\n";
        $envoye = @mail($email, $sujet, $message, $entetes);
        if (!$envoye) error_log('Échec de l\'envoi de l\'e-mail de réinitialisation');
        return $envoye;
    }
}
