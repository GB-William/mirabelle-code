<?php
declare(strict_types=1);

require __DIR__ . '/ContactMailer.php';

const ADRESSE_CONTACT = 'contact@mirabellecode.fr';
const ORIGINES_AUTORISEES = ['https://mirabellecode.fr', 'https://www.mirabellecode.fr'];
const ENVOIS_MAX_PAR_HEURE = 5;

function repondre(int $code, bool $succes): void
{
    http_response_code($code);
    header('Cache-Control: no-store');

    if (strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['ok' => $succes]);
        exit;
    }

    header('Content-Type: text/html; charset=UTF-8');
    $titre = $succes ? 'Demande envoyée' : "Demande non envoyée";
    $texte = $succes
        ? 'Merci ! Votre demande est bien envoyée. Je vous réponds sous 48 heures.'
        : "Votre message n'a pas pu être envoyé. Écrivez-moi à " . ADRESSE_CONTACT . ' ou appelez le 06 60 85 28 60.';
    echo '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex">'
        . '<title>' . $titre . ' — Mirabelle Code</title>'
        . '<link rel="stylesheet" href="/css/base.css"><link rel="stylesheet" href="/css/layout.css">'
        . '<link rel="stylesheet" href="/css/components.css"></head><body>'
        . '<main id="contenu" class="conteneur"><h1>' . $titre . '</h1><p>' . $texte . '</p>'
        . '<p><a href="/html/contact.html">Retour à la page Contact</a></p></main></body></html>';
    exit;
}

// Une adresse IPv6 change facilement à l'intérieur de son bloc /64 : on compte par bloc.
function identifiantVisiteur(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $binaire = @inet_pton($ip);
    if ($binaire !== false && strlen($binaire) === 16) {
        return bin2hex(substr($binaire, 0, 8));
    }
    return $ip;
}

// Dossier hors du site public si l'hébergement le permet, sinon le dossier temporaire.
function dossierLimites(): string
{
    $dossierPrive = dirname(__DIR__, 2) . '/contact-limites';
    if (is_dir($dossierPrive) || @mkdir($dossierPrive, 0700)) {
        if (is_writable($dossierPrive)) {
            return $dossierPrive;
        }
    }
    return sys_get_temp_dir();
}

function limiteAtteinte(): bool
{
    $fichier = dossierLimites() . '/mirabelle-contact-' . hash('sha256', 'mirabelle' . identifiantVisiteur());
    $poignee = @fopen($fichier, 'c+');
    if ($poignee === false) {
        return false;
    }

    try {
        if (!flock($poignee, LOCK_EX)) {
            return false;
        }

        $maintenant = time();
        $envois = [];
        foreach (explode(',', (string) stream_get_contents($poignee)) as $horodatage) {
            if ((int) $horodatage > $maintenant - 3600) {
                $envois[] = (int) $horodatage;
            }
        }
        if (count($envois) >= ENVOIS_MAX_PAR_HEURE) {
            return true;
        }

        $envois[] = $maintenant;
        ftruncate($poignee, 0);
        rewind($poignee);
        fwrite($poignee, implode(',', $envois));
        fflush($poignee);
        return false;
    } finally {
        flock($poignee, LOCK_UN);
        fclose($poignee);
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    repondre(405, false);
}

$origine = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origine !== '' && !in_array($origine, ORIGINES_AUTORISEES, true)) {
    repondre(403, false);
}

if (($_POST['_gotcha'] ?? '') !== '') {
    repondre(200, true);
}

$mailer = new ContactMailer(ADRESSE_CONTACT);
$champs = $mailer->valider($_POST);
if ($champs === []) {
    repondre(422, false);
}

if (limiteAtteinte()) {
    repondre(429, false);
}

try {
    $envoye = $mailer->envoyer($champs);
} catch (\Throwable $erreur) {
    error_log('Formulaire de contact : ' . $erreur->getMessage());
    $envoye = false;
}

repondre($envoye ? 200 : 500, $envoye);
