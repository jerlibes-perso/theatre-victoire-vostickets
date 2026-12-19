# Relais VosTickets du Théâtre Victoire

Deux fois par jour, GitHub Actions lit la billetterie VosTickets du Théâtre Victoire (spectacles, dates, tarifs de chaque date, places restantes, produits cadeaux) et publie le relevé dans `donnees/vostickets.json`.

L'extension Influa VosTickets Sync du site theatrevictoire.com récupère ce relevé et met le site à jour. Le serveur du site n'interroge plus VosTickets.

- Lecture manuelle : onglet Actions, "Releve VosTickets", "Run workflow".
- Un échec de lecture conserve le relevé précédent : le site n'est jamais vidé.

Influa, marque du groupe IA GROUP. Jérôme Libes - Influa.
