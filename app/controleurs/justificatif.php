<?php
/*
 * Téléchargement du justificatif joint à une candidature :
 *   index.php?page=justification&id=NUMERO_ETUDE&participant=NUMERO_PARTICIPANT
 *
 * Seuls peuvent l'ouvrir : le participant lui-même, et le chercheur responsable de l'étude.
 * La condition est écrite directement dans la requête SQL : si elle ne renvoie rien, on répond 404.
 *
 * Fichier inclus par public/index.php.
 */
declare(strict_types=1);

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    fault('Action indisponible.', 'Action unavailable.');
}

$idParticipant = positiveId(query('participant'));
$estParticipant = (int) $account['participant'];
$estChercheur = (int) $account['researcher'];

$requete = $db->prepare('SELECT j.chemin_stockage, j.empreinte
    FROM JustificatifCandidature j
    JOIN Experimentation e USING (id_experimentation)
    WHERE j.id_experimentation = ? AND j.id_participant = ?
      AND (
            (? = 1 AND j.id_participant = ?)
         OR (? = 1 AND e.id_chercheur = ?)
      )');
// les deux cas autorisés : c'est mon propre justificatif, ou je suis le chercheur responsable de l'étude
$requete->execute([$studyId, $idParticipant, $estParticipant, $actor, $estChercheur, $actor]);
$justificatif = $requete->fetch();

if ($justificatif) {
    $justificatif['titre'] = tr('Justificatif de candidature', 'Application supporting document');
} else {
    $justificatif = null; // download() répondra 404
}
Documents::download($config, $justificatif);
