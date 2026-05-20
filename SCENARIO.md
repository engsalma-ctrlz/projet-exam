# Scenario de test - EventHub Pro

## Environnement

- PHP CLI verifie avec `php -l` sur tous les fichiers PHP.
- MySQL EasyPHP importe avec `database/schema.sql`.
- Base utilisee : `eventhub_db`.

## Tests realises

1. Import SQL
   - Commande : import de `database/schema.sql` avec le client MySQL d'EasyPHP.
   - Resultat : succes, tables creees et donnees de test inserees.

2. Verification syntaxe PHP
   - Commande : `php -l` sur tous les fichiers `.php`.
   - Resultat : aucune erreur de syntaxe.

3. Endpoint evenements
   - Fichier teste : `api/events.php`.
   - Resultat : JSON `success: true`, 5 evenements retournes, compteurs d'inscriptions et places disponibles calcules.

4. Endpoint statistiques
   - Fichier teste : `api/stats.php`.
   - Resultat : JSON `success: true`, resume, top 3, statistiques par evenement et inscriptions des 7 derniers jours.

5. Generation PDF ticket
   - Fichier genere : `pdf/samples/ticket_example.pdf`.
   - Resultat : PDF cree avec participant, evenement, token de validation et lien de desinscription.

6. Generation PDF rapport
   - Fichier genere : `pdf/samples/report_example.pdf`.
   - Resultat : PDF cree avec resume executif, liste des inscrits et graphique en barres.

## Parcours utilisateur attendu

1. Ouvrir `http://localhost/eventhub_mvp/index.html`.
2. Rechercher et filtrer les evenements.
3. Creer un evenement depuis l'onglet `Creer`.
4. S'inscrire a un evenement depuis une carte.
5. Telecharger le ticket PDF via le lien retourne dans l'email ou via `pdf/ticket.php`.
6. Consulter le dashboard et le rapport PDF d'un evenement.

## Note

Si aucun SMTP n'est configure, les emails de confirmation et d'alerte sont ecrits dans `mail/outbox` afin que le test reste possible hors ligne.
