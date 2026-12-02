<?php
// Responsable et contact affichés sur la page Protection des données (confidentialite.php).
// Usage : php bin/privacy.php "Nom affiché" adresse@exemple.ch   enregistre (ou remplace) les valeurs
//         php bin/privacy.php                                    affiche les valeurs actuelles
// Le fichier data/privacy.php reste hors de git et n'est pas touché par les mises à jour du site.
require __DIR__ . '/../src/bootstrap.php';

if (PHP_SAPI !== 'cli') {
    exit("À lancer en ligne de commande.\n");
}

$path = (string) cfg('privacy_path');
if ($argc < 3) {
    $c = privacy_contact();
    if ($c['controller'] !== '' && $c['email'] !== '') {
        echo "Responsable : {$c['controller']}\nContact : {$c['email']}\n";
    } else {
        echo "Pas encore renseigné ($path).\n";
    }
    echo "Usage : php bin/privacy.php \"Nom affiché\" adresse@exemple.ch\n";
    exit($c['controller'] !== '' && $c['email'] !== '' ? 0 : 1);
}

$name = trim($argv[1]);
$email = trim($argv[2]);
if ($name === '' || mb_strlen($name) > 120) {
    fwrite(STDERR, "Nom invalide (1 à 120 caractères).\n");
    exit(1);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Adresse e-mail invalide.\n");
    exit(1);
}

$php = "<?php\n// Créé par bin/privacy.php : responsable affiché sur confidentialite.php (hors de git).\nreturn "
    . var_export(['controller' => $name, 'email' => $email], true) . ";\n";
if (file_put_contents($path, $php, LOCK_EX) === false) {
    fwrite(STDERR, "Écriture impossible : $path\n");
    exit(1);
}
@chmod($path, 0640);
echo "Enregistré dans $path\nResponsable : $name\nContact : $email\n";
