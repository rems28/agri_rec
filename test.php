<?php

const CODE_ENTIER = 1;
const CODE_FLOTTANT = 2;
const CODE_NON_NOMBRE = 127;

function detecterTypeNombre(mixed $valeur): int
{
    // Rejette les booléens, tableaux, objets ou chaînes non numériques
    if (is_bool($valeur) || !is_numeric($valeur)) {
        return CODE_NON_NOMBRE; // 127
    }

    // Tout float (y compris 10.0) est traité comme un flottant
    if (is_float($valeur)) {
        return CODE_FLOTTANT; // 2
    }

    // Cas int ou chaîne numérique (ex. "42", "3.14", "12,5", "10.0")
    $chaine = trim((string)$valeur);

    if (str_contains($chaine, '.') || str_contains($chaine, ',')) {
        return CODE_FLOTTANT; // 2
    }

    return CODE_ENTIER; // 1
}

function formaterMessageSelonCode(int $code, mixed $valeur): string
{
    return match ($code) {
        CODE_ENTIER     => "C'est un nombre entier : {$valeur}",
        CODE_FLOTTANT   => "C'est un nombre flottant : {$valeur}",
        CODE_NON_NOMBRE => "Ce n'est pas un nombre : " . (is_scalar($valeur) ? (string)$valeur : gettype($valeur)),
        default         => "Code inconnu ({$code})",
    };
}

// Exemple d'utilisation
$entrees = [42, "42", 10.0, "10.0", 3.14, "12,5", "abc", true];

foreach ($entrees as $entree) {
    $code = detecterTypeNombre($entree);
    echo "[Code {$code}] " . formaterMessageSelonCode($code, $entree) . PHP_EOL;
}
