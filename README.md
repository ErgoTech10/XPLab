<p align="center">
  <img src="docs/images/xplab-icone.svg" width="72" height="72" alt="Logo XPLab">
</p>

<h1 align="center">XPLab</h1>

<p align="center"><strong>Portail de gestion des expérimentations du LIUM</strong></p>

<p align="center">
  <img src="docs/images/xplab-reperes.svg" width="236" height="28" alt="PHP, MariaDB et trois espaces">
</p>

<p align="center">
  <a href="#le-besoin">🎯 Le besoin</a> ·
  <a href="#fonctionnalités">🧪 Fonctionnalités</a> ·
  <a href="#architecture-et-données">🗂️ Architecture</a> ·
  <a href="#lancer-la-démonstration">▶️ Démonstration</a> ·
  <a href="#équipe">👥 Équipe</a>
</p>

XPLab est un portail web développé par ErgoTech10 pour faciliter l’organisation des expérimentations du Laboratoire d’Informatique de l’Université du Mans (LIUM). Il relie la préparation des études, les candidatures, les réservations et le suivi des participations dans une même application.

> [!NOTE]
> Cette première étape présente le projet et sa conception. Les sources de l’application et le ZIP de démonstration seront ajoutés ensuite.

## Le besoin

Une expérimentation mobilise des participants, une équipe de recherche, des salles et des équipements. Le laboratoire doit pouvoir coordonner ces ressources et suivre chaque participation, de la candidature à la présence en séance.

Le cahier des charges décrit six profils. Il détaille les besoins du participant, de l’enseignant-chercheur, du gestionnaire de laboratoire, du responsable d’équipe de recherche, du directeur de laboratoire et de l’administrateur.

La base de données et l’application web couvrent le parcours du participant, de l’enseignant-chercheur et du gestionnaire de laboratoire.

1. L’enseignant-chercheur prépare l’étude et définit les critères de participation.
2. Le gestionnaire planifie les séances selon la disponibilité des salles et du matériel.
3. Le participant consulte les études compatibles avec son profil et réserve un créneau après avoir donné son consentement.
4. L’enseignant-chercheur examine les candidatures lorsque l’étude requiert une validation.
5. Après la séance, l’enseignant-chercheur enregistre la présence et l’éventuelle rétribution.

## Fonctionnalités

| Espace | Actions disponibles |
| --- | --- |
| 👤 **Participant** | Renseigner son profil, consulter les études compatibles, réserver ou annuler un créneau et retrouver ses inscriptions et ses documents. |
| 🔬 **Enseignant-chercheur** | Créer une étude, définir ses critères, associer ses documents, traiter les candidatures, émarger les séances, valider et émettre les rétributions, écrire aux participants et consulter les statistiques de participation. |
| 📅 **Gestionnaire de laboratoire** | Consulter le planning, traiter les demandes de créneaux, gérer la disponibilité des salles et des équipements, suivre leur utilisation et régler les paramètres de l’application. |

L’interface est disponible en français et en anglais, avec un thème clair et un thème sombre. L’entrée dans les trois espaces, le changement de langue et de thème et plusieurs actions courantes ont été testés au clavier.

### Sécurité

L’application utilise des requêtes SQL préparées, des jetons CSRF pour les formulaires et des contrôles d’accès par rôle. Un journal d’activité trace les opérations. Lors de la validation locale du 17 novembre 2026, 43 tests automatisés ont réussi. Ils couvraient notamment les injections SQL, les failles XSS, les droits d’accès, les sessions et la protection contre la force brute.

## Architecture et données

Le portail utilise **PHP** et **MariaDB**. Les contrôleurs traitent les actions des utilisateurs, les modèles accèdent aux données avec PDO et les vues affichent les espaces de l’application.

| Dossier | Contenu |
| --- | --- |
| `public/` | Point d’entrée web et ressources de l’interface. |
| `app/` | Contrôleurs, modèles, vues et services partagés. |
| `bdd/rendu/` | Scripts de création, d’insertion et d’exploitation de la base. |
| `bdd/migrations/` | Évolutions du schéma nécessaires à l’application. |
| `config/` | Exemple de configuration. |
| `scripts/` | Préparation de la démo Windows, migrations et maintenance. |
| Racine du dépôt | Lanceurs `Lancer XPLab.cmd` pour Windows et `lancer-demo-iut.sh` pour Linux. |

Le modèle distingue **l’inscription à une étude** de **la réservation d’une séance**. Une même inscription peut ainsi être associée à plusieurs créneaux, avec un suivi propre à chaque réservation. Les contrôles de disponibilité prennent en compte les chevauchements tout en autorisant les séances consécutives.

Le modèle initial a été décliné en SQL Server et en MySQL. La version MySQL est celle utilisée avec MariaDB pour le portail. Les scripts d’exploitation contiennent neuf procédures stockées réparties entre les trois profils. Exécutez le script de création sur une instance de développement. Il supprime puis recrée la base `XPLab_SAE3`.

### Modèle conceptuel des données

Le schéma représente le modèle initial, avant les ajouts nécessaires à l’application web.

[![Modèle conceptuel des données XPLab avec les études, les participants et les ressources du laboratoire](docs/images/xplab-mcd.webp)](docs/images/xplab-mcd.webp)

## Lancer la démonstration

La démonstration utilise une base temporaire et des données fictives. Les données initiales sont rechargées au prochain lancement. Choisissez un profil depuis la page d’accueil pour explorer son espace.

### Sous Windows

1. Téléchargez `XPLab-Demo-Windows-x64.zip` et extrayez l’archive complète.
2. Double-cliquez sur `Lancer XPLab.cmd`.
3. Choisissez un profil de démonstration dans le navigateur. Gardez le terminal ouvert pendant l’essai. `Ctrl+C` arrête la démonstration.

Le ZIP inclut Python, PHP et MariaDB en versions portables. Si le navigateur ne s’ouvre pas, utilisez l’adresse locale affichée dans le terminal.

#### Préparer le ZIP depuis les sources

Dans GitHub, lancez le workflow **Préparer la démo Windows** depuis **Actions**, puis récupérez `XPLab-Demo-Windows-x64.zip` dans les artefacts de l’exécution. Le workflow vérifie que le portail démarre avec les dépendances embarquées avant de fournir le ZIP.

La même construction peut être lancée sous Windows depuis la racine des sources.

```powershell
.\scripts\paqueter-demo-windows.ps1
```

L’archive est créée dans `dist/`.

### Sous Linux

Installez **Bash**, **PHP CLI avec PDO MySQL**, les outils **MariaDB** (`mariadb`, `mariadbd`, `mariadb-install-db`) et **curl**. Depuis la racine des sources, exécutez la commande sous votre compte utilisateur.

```bash
bash ./lancer-demo-iut.sh
```

Ouvrez `http://127.0.0.1:8766/` dans votre navigateur. Appuyez sur `Ctrl+C` dans le terminal pour arrêter la démonstration.

## Documentation

| Document | Contenu |
| --- | --- |
| **Cahier des charges** | Besoins, scénarios d’usage, spécifications fonctionnelles et maquettes. |
| **Dossier de conception de la base de données** | Règles de gestion, dictionnaire des données et modèles conceptuel et logique. |
| **Manuel utilisateur** | Parcours illustrés pour les participants, les enseignants-chercheurs et les gestionnaires. |

## Équipe

- Berat DASTAN
- Yannis CHEVALLIER
- Maceo MORIN

ErgoTech10 a mené le projet de l’analyse des besoins jusqu’à la réalisation d’une application de démonstration, en passant par les maquettes d’interface et la conception de la base de données. Le projet a été planifié sur une base de **120 heures par membre de l’équipe**, soit **360 heures au total**.

## Contributions

| Activité | Berat DASTAN | Yannis CHEVALLIER | Maceo MORIN |
| --- | ---: | ---: | ---: |
| Analyse | 45 % | 30 % | 25 % |
| Conception de la base de données | 35 % | 30 % | 35 % |
| Codage et tests | 35 % | 35 % | 30 % |
| Manuel utilisateur | 25 % | 35 % | 40 % |
| **Répartition globale** | **35 %** | **32,5 %** | **32,5 %** |

Les pourcentages indiquent la part de chaque membre dans les activités du projet.

- **Berat DASTAN** a rédigé les parties 1 à 5 du cahier des charges, hors maquettes Figma, dont les fiches fonctionnelles et les parcours de navigation. Il a également contribué aux scripts SQL Server et MySQL, au codage et aux tests.
- **Yannis CHEVALLIER** a participé à l’analyse des besoins et à la conception de la base de données. Il a contribué au codage et aux tests à parts égales avec Berat, ainsi qu’à la rédaction du manuel utilisateur.
- **Maceo MORIN** a contribué à l’analyse des besoins, à la conception de la base de données, au codage et aux tests. Il a assuré la plus grande part du travail sur le manuel utilisateur.

Yannis et Maceo ont aussi réalisé ensemble les maquettes Figma, la planification, l’analyse des risques et les annexes du cahier des charges.
