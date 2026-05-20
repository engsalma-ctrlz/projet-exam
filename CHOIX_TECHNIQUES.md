# Choix techniques - EventHub Pro

## Compatibilite PHP

Le projet reste compatible PHP 7 : pas de framework, pas de syntaxe PHP 8 obligatoire, et uniquement PDO pour l'acces aux donnees.

## Base de donnees

Les inscriptions sont stockees dans `registrations` avec une contrainte unique `(event_id, email)` pour bloquer les doublons. Les suppressions d'evenements entrainent la suppression des inscriptions via `ON DELETE CASCADE`.

L'index `idx_events_date_category (event_date, category)` accelere les recherches combinees par date et categorie dans `api/events.php`.

## Securite

Toutes les requetes applicatives utilisent PDO prepare/execute. Les donnees entrantes sont validees cote PHP : champs obligatoires, email valide, capacite positive et date parseable.

L'inscription est transactionnelle : l'evenement est verrouille pendant le controle de capacite et l'insertion, ce qui evite les depassements de places en cas d'inscriptions simultanees.

## Emails

`config/mailer.php` charge PHPMailer si la bibliotheque est presente et si des variables SMTP sont configurees. Sinon, un mailer de secours ecrit les emails dans `mail/outbox`, ce qui permet de tester le projet sans SMTP externe.

## Anti-doublon alerte 80%

La colonne `events.alert_sent` sert de verrou persistant. L'alerte est declenchee avec :

```sql
UPDATE events SET alert_sent = 1 WHERE id = :id AND alert_sent = 0
```

Si `rowCount()` vaut 0, l'alerte a deja ete envoyee. Cette approche evite les doublons meme si plusieurs participants s'inscrivent rapidement.

## PDF

Pour garantir un rendu fonctionnel sans Composer, TCPDF ou Dompdf, le projet inclut `pdf/SimplePdf.php`, un generateur PDF minimal en PHP pur. Il produit les tickets et rapports demandes, avec plusieurs pages, informations principales et graphique en barres.

Dans un contexte production, TCPDF serait preferable pour la mise en page avancee et les QR codes reels, mais le choix autonome rend le rendu evaluable directement dans EasyPHP.

## Frontend

Le frontend est en JavaScript vanilla : `fetch`, gestion des erreurs reseau, recherche debounced a 400 ms, polling dashboard toutes les 30 secondes et mise a jour locale de la capacite apres inscription.

## Bonus MVC

Le projet garde les URLs historiques (`api/events.php`, `events/register.php`, etc.) pour ne pas casser le frontend, mais ces fichiers sont maintenant de simples points d'entree. La logique est separee en MVC :

- `controllers/` : orchestration des requetes HTTP (`AuthController`, `EventController`, `StatsController`).
- `models/` : acces aux donnees et logique metier proche de la base (`User`, `Event`, `Registration`, `Stats`).
- `core/Controller.php` : helpers communs aux controleurs.
- `auth/session.php` : gestion de session partagee.

Cette organisation rend le code plus maintenable : les endpoints ne contiennent plus la logique SQL, et les operations metier peuvent etre reutilisees depuis plusieurs controleurs.
