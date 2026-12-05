<?php
declare(strict_types=1);

return static function (PDO $db): void {
    $lots = $db->query('SELECT * FROM Equipement WHERE quantite > 1 ORDER BY id_equipement FOR UPDATE')->fetchAll(PDO::FETCH_ASSOC);
    $add = $db->prepare('INSERT INTO Equipement (id_laboratoire, reference, designation, etat, quantite, consignes) VALUES (?, ?, ?, ?, 1, ?)');
    $single = $db->prepare('UPDATE Equipement SET quantite = 1 WHERE id_equipement = ?');
    $agenda = $db->prepare("SELECT a.id_experimentation, a.numero, c.debut, c.fin
        FROM AffectationEquipement a JOIN Creneau c USING (id_experimentation, numero)
        WHERE a.id_equipement = ? AND c.statut = 'OUVERT' ORDER BY c.debut, c.fin, a.id_experimentation, a.numero");
    $allocate = $db->prepare('UPDATE AffectationEquipement SET id_equipement = ?
        WHERE id_experimentation = ? AND numero = ? AND id_equipement = ?');
    $incident = $db->prepare('UPDATE IncidentSession SET id_equipement = ?
        WHERE id_experimentation = ? AND numero = ? AND id_equipement = ?');
    $proposals = $db->prepare("SELECT id_proposition, equipements, debut, fin, id_experimentation, numero_creneau
        FROM PropositionCreneau WHERE id_salle IN (SELECT id_salle FROM Salle WHERE id_laboratoire = ?)");
    $moveProposal = $db->prepare('UPDATE PropositionCreneau SET equipements = ? WHERE id_proposition = ?');
    $now = gmdate('Y-m-d H:i:s');
    foreach ($lots as $lot) {
        $id = (int) $lot['id_equipement'];
        $addUnit = static function (int $unit, string $state) use ($db, $add, $lot, $id): int {
            $reference = 'U-' . $id . '-' . $unit . '-' . bin2hex(random_bytes(4));
            $add->execute([$lot['id_laboratoire'], $reference, $lot['designation'], $state, $lot['consignes']]);
            return (int) $db->lastInsertId();
        };
        $units = [$id => []];
        for ($index = 2; $index <= (int) $lot['quantite']; $index++) {
            $units[$addUnit($index, $lot['etat'])] = [];
        }
        $activeUnits = array_keys($units);
        $single->execute([$id]);
        $agenda->execute([$id]);
        $assigned = [];
        foreach ($agenda->fetchAll(PDO::FETCH_ASSOC) as $slot) {
            $selected = null;
            foreach ($activeUnits as $unit) {
                $last = end($units[$unit]);
                if ($last === false || $last['fin'] <= $slot['debut']) {
                    $selected = $unit;
                    break;
                }
            }
            if ($selected === null) {
                if ($slot['fin'] >= $now) {
                    throw new RuntimeException('Un lot a plus de créneaux actifs simultanés que d’unités enregistrées.');
                }
                // Une capacité ancienne peut avoir été réduite après ces séances.
                $selected = $addUnit(count($units) + 1, 'HORS_SERVICE');
            }
            $units[$selected][] = $slot;
            $assigned[$slot['id_experimentation'] . ':' . $slot['numero']] = $selected;
            if ($selected !== $id) {
                $row = [$selected, $slot['id_experimentation'], $slot['numero'], $id];
                $allocate->execute($row);
                $incident->execute($row);
            }
        }
        $proposals->execute([$lot['id_laboratoire']]);
        foreach ($proposals->fetchAll(PDO::FETCH_ASSOC) as $proposal) {
            $equipment = json_decode($proposal['equipements'], true, flags: JSON_THROW_ON_ERROR);
            $index = array_search($id, array_map('intval', $equipment), true);
            if ($index === false) {
                continue;
            }
            $unit = $assigned[$proposal['id_experimentation'] . ':' . $proposal['numero_creneau']] ?? $id;
            if ($proposal['numero_creneau'] === null) {
                foreach ($activeUnits as $candidate) {
                    if (!array_filter($units[$candidate], static fn(array $slot): bool =>
                        $slot['debut'] < $proposal['fin'] && $proposal['debut'] < $slot['fin'])) {
                        $unit = $candidate;
                        break;
                    }
                }
            }
            $equipment[$index] = $unit;
            $moveProposal->execute([json_encode($equipment, JSON_THROW_ON_ERROR), $proposal['id_proposition']]);
        }
    }
};
