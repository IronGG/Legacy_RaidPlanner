<?php
// Déclaration de protection des données (art. 19 LPD) : accessible sans connexion, liée dans le pied de page.
require __DIR__ . '/../src/bootstrap.php';

const PRIVACY_UPDATED = '28 décembre 2026';

/** « 6 mois », « 45 jours »… */
function privacy_duration(int $days): string
{
    if ($days >= 30 && $days % 30 === 0) return ($days / 30) . ' mois';
    return $days . ($days > 1 ? ' jours' : ' jour');
}

['controller' => $controller, 'email' => $email] = privacy_contact();
$legion = (string) (cfg('aion_legion') ?: 'Legacy');
$server = (string) aion_settings()['server_name'];
$purgeDays = (int) (cfg('inactive_purge_days') ?? 0);
$backupHours = (int) cfg('backup_every_hours');
$backupDays = (int) round(max(1, (int) cfg('backup_keep')) * $backupHours / 24);
$botLogLimit = defined('BOT_LOG_LIMIT') ? BOT_LOG_LIMIT : 50;
$mail = $email !== '' ? '<a href="mailto:' . e($email) . '">' . e($email) . '</a>' : 'un officier de la légion';
$me = current_member();
$publicPages = site_feature_enabled('portal') || site_feature_enabled('journal') || site_feature_enabled('legion_announcements');

// La page reste lisible par tous, mais les moteurs de recherche ne l'indexent pas.
header('X-Robots-Tag: noindex');
page_header('Protection des données', 'privacy');
?>
<article class="privacy">
  <?php if (($controller === '' || $email === '') && $me && is_leader($me)): ?>
  <p class="flash flash-error" role="status">Responsable ou contact non renseigné. Sur le serveur : <code>php bin/privacy.php "Nom affiché" adresse@exemple.ch</code></p>
  <?php endif; ?>
  <h1>Protection des données</h1>
  <p class="lede">Cette page explique quelles données le site de la légion <?= e($legion) ?> enregistre, à quoi elles servent, qui peut les voir et comment les faire corriger ou supprimer.</p>
  <p class="privacy-date">Dernière mise à jour : <?= e(PRIVACY_UPDATED) ?></p>

  <section class="privacy-summary" aria-labelledby="privacy-short">
    <h2 id="privacy-short">En bref</h2>
    <ul>
      <li>Le site sert uniquement à organiser les activités de la légion <?= e($legion) ?> sur AION 2<?= $server !== '' ? ' (serveur ' . e($server) . ')' : '' ?>.</li>
      <li>Il ne te demande ni ton vrai nom, ni ton adresse e-mail, ni ton numéro de téléphone.</li>
      <li>Aucune publicité, aucun outil de mesure d’audience, aucune donnée vendue.</li>
      <li>Le site est hébergé en Suisse. Seuls les messages et les commandes du bot, ainsi que la liaison de compte, passent par Discord, aux États-Unis.</li>
      <li><?= $purgeDays > 0 ? 'Ton compte est supprimé après ' . e(privacy_duration($purgeDays)) . ' sans visite, ou quand tu veux' : 'Tu peux supprimer ton compte quand tu veux' ?> depuis Paramètres du compte.</li>
    </ul>
  </section>

  <section aria-labelledby="privacy-who">
    <h2 id="privacy-who">Qui est responsable</h2>
    <p>Le site est géré par <?= $controller !== '' ? e($controller) : 'l’administrateur du site' ?> pour la légion <?= e($legion) ?>. Pour toute question sur tes données, ou pour exercer tes droits, écris à <?= $mail ?>.</p>
  </section>

  <section aria-labelledby="privacy-data">
    <h2 id="privacy-data">Données enregistrées</h2>
    <ul class="privacy-list">
      <li><strong>Ton compte.</strong> Pseudo de connexion, mot de passe, rang et permissions (membre, raid lead, officier, admin), vérification par un officier, date de création, date de ta dernière visite, et l’avatar que tu envoies si tu en mets un. Le mot de passe n’est jamais enregistré en clair : le site n’en garde qu’une empreinte irréversible.</li>
      <li><strong>Tes personnages AION 2.</strong> Nom, classe, rôle, niveau, GS, CP, légion, ainsi que l’identifiant et le portrait de leur fiche sur le site officiel du jeu.</li>
      <li><strong>L’équipement de tes personnages (Mon stuff).</strong> Quand tu cliques sur Actualiser l’équipement, le site copie depuis la fiche publique officielle du personnage : équipement et Arcanas, apparences, ailes et familier, compétences et Stigmas, statistiques, titres et tableaux de Daevanion, avec la date du relevé. Rien n’est relevé sans ta demande, et chaque actualisation remplace la précédente.</li>
      <li><strong>Ton Journal du Daeva.</strong> Les missions d’intégration accomplies et leur date. Certaines se valident d’elles-mêmes d’après ton compte : Discord lié, personnage principal renseigné, équipement relevé, première inscription à une salle ou à une war.</li>
      <li><strong>L’organisation de la légion.</strong> Tes disponibilités et créneaux, ce que tu proposes (helper, shot caller, clear de la semaine), ta connaissance des raids et tes objectifs, ta progression et ta checklist, tes inscriptions aux salles, aux wars et aux rosters (place, réserve, heure d’arrivée) et l’historique des salles.</li>
      <li><strong>Discord, si tu l’utilises.</strong> Ton identifiant et ton nom Discord, quand tu lies ton compte, que tu réponds avec les boutons du bot ou qu’un officier les indique. Si tu réponds avec les boutons sans avoir encore de compte, un profil est créé à partir de ton pseudo Discord. Une salle créée avec les commandes /raid ou /donjon est enregistrée à ton nom, comme sur le site.</li>
      <li><strong>Données techniques.</strong> Un cookie de session pour rester connecté, l’adresse IP des tentatives de connexion, pour bloquer les essais répétés, et le numéro de chaque interaction avec le bot, pour ne pas traiter deux fois le même clic ou la même commande.</li>
    </ul>
    <p>Si tu faisais partie du recensement de la légion, ton profil a été préparé à partir de ce tableau (pseudo, classe, disponibilités, remarques éventuelles) avant ta première connexion.</p>
  </section>

  <section aria-labelledby="privacy-why">
    <h2 id="privacy-why">À quoi elles servent</h2>
    <ul>
      <li>Composer les groupes de raid, de donjon, d’Abysses et de war, et gérer les places et la réserve.</li>
      <li>Suivre les disponibilités et la progression de la légion.</li>
      <li>Tenir à jour le GS et le CP de tes personnages en lisant leur fiche sur le site officiel d’AION 2.</li>
      <li>Afficher l’équipement et les statistiques de tes personnages sur le site et, quand on le demande au bot, sur Discord.</li>
      <li>Accompagner les nouveaux membres avec le Journal du Daeva et ses tutoriels.</li>
      <li>Annoncer les activités et envoyer les rappels sur le Discord de la légion, et y relayer les annonces de la légion et les actualités officielles d’AION 2.</li>
      <li>Protéger les comptes et faire des sauvegardes.</li>
    </ul>
    <p>Elles ne servent à rien d’autre : ni publicité, ni profilage, ni revente.</p>
  </section>

  <section aria-labelledby="privacy-access">
    <h2 id="privacy-access">Qui peut les voir</h2>
    <ul class="privacy-list">
      <li><strong>Les membres connectés</strong> voient les salles, les wars et les rosters, avec les personnages inscrits.</li>
      <li><strong>Les raid leads</strong> voient aussi la liste des membres et leurs profils, sans pouvoir les modifier.</li>
      <li><strong>Les officiers et les admins</strong> voient et gèrent les profils des rangs inférieurs pour organiser la légion.</li>
      <li><strong>L’équipement de tes personnages</strong> : sur le site, toi seul le vois. Sur Discord, les fiches du bot sont privées : seul celui qui fait la demande les voit. Les raid leads, officiers et admins peuvent demander celle d’un membre, toujours en privé. Si les admins l’autorisent, la fiche que tu demandes pour ton propre personnage s’affiche dans le salon, pour tous ceux qui y ont accès.</li>
      <li><strong>Ton Journal du Daeva</strong> : toi seul, sur le site et en privé sur Discord.</li>
      <li><strong>Le responsable du site</strong> est le seul à avoir accès au serveur et à la base de données, pour la maintenance et les sauvegardes.</li>
    </ul>
    <?php if ($publicPages): ?>
    <p>Sans connexion, on voit les pages de connexion, d’inscription, d’activation et celle-ci, ainsi que le contenu que les officiers rendent public : portail d’accueil, annonces, règlement et tutoriels. Les visiteurs n’y voient ni liste de membres ni inscriptions, seulement le nombre de membres, de personnages et de raids actifs.</p>
    <?php else: ?>
    <p>Sans connexion, on ne voit que les pages de connexion, d’inscription, d’activation et celle-ci.</p>
    <?php endif; ?>
  </section>

  <section aria-labelledby="privacy-third">
    <h2 id="privacy-third">Services externes</h2>
    <dl class="privacy-services">
      <dt>Infomaniak, Suisse</dt>
      <dd>Infomaniak Network SA, à Genève, héberge le site, la base de données et les sauvegardes dans ses centres de données en Suisse. Comme tout hébergeur, Infomaniak enregistre les visites (adresse IP, date, page demandée, navigateur) dans des journaux techniques qu’il garde quelques jours.</dd>
      <dt>Discord, États-Unis</dt>
      <dd>Le bot de la légion publie sur le serveur Discord les annonces de wars et de salles, les rappels et les compositions officielles. Les annonces ne donnent que des nombres d’inscrits, ainsi que le nom du créateur et la description de la salle. Les compositions sont des images avec le nom, le rôle, la classe et le CP de chaque personnage placé. Si ton compte est lié, le bot peut aussi t’envoyer tes convocations de roster en message privé. Il relaie aussi les annonces de la légion (titre et texte si elles sont publiques sur le portail, sinon un simple avis), les actualités officielles d’AION 2 et un message d’accueil, sans données de membres. Ses commandes affichent la fiche d’un personnage (équipement, statistiques, compétences, Daevanion) et ta progression dans le Journal du Daeva ; la section « Qui peut les voir » précise qui y a accès. Quand tu cliques sur un bouton du bot ou utilises une commande, Discord transmet au site ton identifiant, ton pseudo et tes rôles sur le serveur, pour retrouver ton profil ; le site n’en garde que ton identifiant et ton nom Discord. Discord Inc. adhère au Swiss-U.S. Data Privacy Framework, que le Conseil fédéral reconnaît comme offrant un niveau de protection adéquat. Les messages déjà publiés restent sur Discord jusqu’à leur suppression.</dd>
      <dt>NCSOFT, Corée du Sud</dt>
      <dd>Pour lire les informations publiques de tes personnages, le site interroge le site officiel d’AION 2 avec leur nom et leur identifiant : la fiche du personnage, puis, quand tu actualises Mon stuff, son équipement, ses statistiques, ses compétences et son Daevanion. Le site y lit aussi les actualités officielles du jeu. Ton navigateur charge les portraits, les emblèmes de classe et les icônes d’objets depuis les serveurs de NCSOFT, l’éditeur du jeu, qui voit alors ton adresse IP.</dd>
      <dt>Sites d’équipement</dt>
      <dd>Les boutons kisk.app, shugo.gg et questlog.gg ouvrent la fiche d’un personnage sur ces sites. Rien ne leur est envoyé tant que tu ne cliques pas.</dd>
    </dl>
  </section>

  <section aria-labelledby="privacy-time">
    <h2 id="privacy-time">Combien de temps</h2>
    <ul class="privacy-list">
      <li><strong>Ton compte et ses données</strong> restent tant que tu utilises le site.<?php if ($purgeDays > 0): ?> Après <?= e(privacy_duration($purgeDays)) ?> sans visite, le compte est supprimé automatiquement, sauf pour les admins.<?php endif; ?> Tu peux aussi le supprimer toi-même à tout moment.</li>
      <li><strong>Après une suppression</strong>, tes personnages et leur relevé d’équipement, tes inscriptions, tes disponibilités, ta progression et ton Journal du Daeva sont effacés. Dans l’historique des salles, ton nom est remplacé par «&nbsp;[Compte supprimé]&nbsp;».</li>
      <?php if ($backupHours > 0): ?><li><strong>Sauvegardes</strong> : une toutes les <?= $backupHours ?> heures, gardées <?= e(privacy_duration($backupDays)) ?>. Une donnée effacée disparaît donc aussi des sauvegardes après <?= e(privacy_duration($backupDays)) ?> au plus. Les sauvegardes faites à la main avant une maintenance sont supprimées quand elles ne servent plus.</li><?php endif; ?>
      <li><strong>Adresse IP des tentatives de connexion</strong> : <?= (int) (AUTH_WINDOW / 60) ?> minutes, puis effacée au nettoyage quotidien.</li>
      <li><strong>Code d’activation</strong> : valable <?= e(privacy_duration((int) (ACTIVATION_TTL / 86400))) ?>.</li>
      <li><strong>Cookie de session</strong> : 30 jours au plus, ou jusqu’à ta déconnexion.</li>
      <li><strong>Journal du bot Discord</strong> : seulement les <?= (int) $botLogLimit ?> dernières actions.</li>
      <li><strong>Numéros des interactions Discord</strong> : 15 minutes.</li>
    </ul>
  </section>

  <section aria-labelledby="privacy-cookies">
    <h2 id="privacy-cookies">Cookies</h2>
    <p>Le site utilise un seul cookie, «&nbsp;guildraid&nbsp;», indispensable pour la connexion et la protection des formulaires. Il n’y a aucun cookie publicitaire ni de mesure d’audience. Le site mesure seulement ses temps de chargement, sans lien avec ton compte, et efface ces mesures après 30 jours. Ton navigateur garde aussi, sans les envoyer au site, deux réglages d’affichage : la pause des animations des thèmes d’événement, ainsi que le volume et la position du lecteur audio du portail, effacés à la fermeture de l’onglet.</p>
  </section>

  <section aria-labelledby="privacy-security">
    <h2 id="privacy-security">Sécurité</h2>
    <p>Les échanges passent en HTTPS. Les mots de passe sont protégés par un hachage lent et par une clé secrète conservée à part. Chaque page vérifie ton rang avant d’afficher ou de modifier quoi que ce soit, et les tentatives de connexion répétées sont bloquées. Les sauvegardes sont stockées hors de la partie publique du site, et les clés du bot Discord sont chiffrées.</p>
  </section>

  <section aria-labelledby="privacy-rights">
    <h2 id="privacy-rights">Tes droits</h2>
    <ul class="privacy-list">
      <li><strong>Voir et corriger tes données</strong> : la plupart se modifient directement dans ton profil.</li>
      <li><strong>Supprimer ton compte</strong> : Paramètres du compte, puis Zone dangereuse.</li>
      <li><strong>Délier ton compte Discord</strong> : Paramètres du compte, puis Compte Discord.</li>
      <li><strong>Obtenir une copie de tes données</strong>, ou faire toute autre demande : écris à <?= $mail ?>. Tu reçois une réponse dans les 30 jours.</li>
    </ul>
    <p>Si tu estimes que tes données sont mal traitées, tu peux t’adresser au Préposé fédéral à la protection des données et à la transparence (<a href="https://www.edoeb.admin.ch/" rel="noopener noreferrer">PFPDT</a>). Si tu vis dans l’Union européenne, tu peux aussi contacter l’autorité de protection des données de ton pays.</p>
  </section>

  <section aria-labelledby="privacy-changes">
    <h2 id="privacy-changes">Modifications</h2>
    <p>Si cette page change, la date en haut est mise à jour.</p>
  </section>
</article>
<?php page_footer();
