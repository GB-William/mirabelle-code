<?php
declare(strict_types=1);

final class ContactMailer
{
    private const PROJETS = ['Site vitrine', 'Logiciel sur mesure', 'Maintenance', 'Autre'];

    private string $destinataire;

    public function __construct(string $destinataire)
    {
        $this->destinataire = $destinataire;
    }

    /** @return array<string, string> champs valides, ou tableau vide si la demande est refusée */
    public function valider(array $entree): array
    {
        $champs = [];
        foreach (['nom', 'entreprise', 'email', 'telephone', 'projet', 'message'] as $nom) {
            $valeur = $entree[$nom] ?? '';
            $champs[$nom] = is_string($valeur) ? trim($valeur) : '';
        }

        $longueursMax = ['nom' => 100, 'entreprise' => 100, 'email' => 254, 'telephone' => 20, 'message' => 3000];
        foreach ($longueursMax as $nom => $max) {
            if (mb_strlen($champs[$nom], 'UTF-8') > $max || !mb_check_encoding($champs[$nom], 'UTF-8')) {
                return [];
            }
        }

        $telephoneValide = $champs['telephone'] === ''
            || preg_match('/^\+?\d[\d .-]{7,18}\d$/', $champs['telephone']) === 1;

        if ($champs['nom'] === ''
            || $champs['message'] === ''
            || filter_var($champs['email'], FILTER_VALIDATE_EMAIL) === false
            || !in_array($champs['projet'], self::PROJETS, true)
            || !$telephoneValide
            || preg_match('/[\r\n]/', $champs['nom'] . $champs['entreprise']) === 1
        ) {
            return [];
        }

        return $champs;
    }

    /** @param array<string, string> $champs */
    public function envoyer(array $champs): bool
    {
        $sujet = '=?UTF-8?B?' . base64_encode('Demande de contact : ' . $champs['projet']) . '?=';

        $corps = "Nouvelle demande envoyée depuis mirabellecode.fr\n\n"
            . 'Nom : ' . $champs['nom'] . "\n"
            . 'Entreprise : ' . ($champs['entreprise'] !== '' ? $champs['entreprise'] : '-') . "\n"
            . 'E-mail : ' . $champs['email'] . "\n"
            . 'Téléphone : ' . ($champs['telephone'] !== '' ? $champs['telephone'] : '-') . "\n"
            . 'Type de projet : ' . $champs['projet'] . "\n\n"
            . "Message :\n" . $champs['message'] . "\n";

        $entetes = [
            'From' => 'Site Mirabelle Code <' . $this->destinataire . '>',
            'Reply-To' => $champs['email'],
            'MIME-Version' => '1.0',
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Transfer-Encoding' => '8bit',
        ];

        return mail($this->destinataire, $sujet, $corps, $entetes, '-f' . $this->destinataire);
    }
}
