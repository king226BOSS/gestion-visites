<?php
function sanitize($value) {
    return htmlspecialchars(trim($value), ENT_QUOTES, 'UTF-8');
}

date_default_timezone_set('Africa/Ouagadougou');

$error = '';
$success = false;
$message = '';
$record = null;

$host = '127.0.0.1';
$db   = 'gestion_visites';
$user = 'root';
$pass = '';
$charset = 'utf8';

$dsnBase = "mysql:host=$host;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];

$pdo = null;
try {
    $pdo = new PDO($dsnBase, $user, $pass, $options);
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$db` CHARACTER SET utf8 COLLATE utf8_general_ci");
    $pdo->exec("USE `$db`");
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS visites (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            nom VARCHAR(100) NOT NULL,
            prenom VARCHAR(100) NOT NULL,
            motif TEXT NOT NULL,
            telephone VARCHAR(50) NOT NULL,
            personne VARCHAR(100) NOT NULL,
            arrivee DATETIME NOT NULL,
            depart DATETIME DEFAULT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8"
    );
} catch (PDOException $e) {
    $error = 'Erreur de connexion à la base de données : ' . $e->getMessage();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo) {
    if (isset($_POST['action'])) {
        if ($_POST['action'] === 'arrival') {
            $nom = sanitize($_POST['nom'] ?? '');
            $prenom = sanitize($_POST['prenom'] ?? '');
            $motif = sanitize($_POST['motif'] ?? '');
            $telephone = sanitize($_POST['telephone'] ?? '');
            $personne = sanitize($_POST['personne'] ?? '');
            $arrivee = date('Y-m-d H:i:s');

            $validPhone = preg_match('/^\+226[0-9]{8}$/', $telephone);
            $validName = preg_match('/^[A-Za-zÀ-ÖØ-öø-ÿ ]+$/u', $nom);
            $validPrenom = preg_match('/^[A-Za-zÀ-ÖØ-öø-ÿ ]+$/u', $prenom);
            $validPersonne = preg_match('/^[A-Za-zÀ-ÖØ-öø-ÿ ]+$/u', $personne);

            if (!$nom || !$prenom || !$motif || !$telephone || !$personne) {
                $error = 'Veuillez remplir tous les champs obligatoires.';
            } elseif (!$validName || !$validPrenom || !$validPersonne) {
                $error = 'Nom, prénom et personne doivent comporter uniquement des lettres et des espaces.';
            } elseif (!$validPhone) {
                $error = 'Le numéro doit être au format +226XXXXXXXX (numéro du Burkina Faso).';
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO visites (nom, prenom, motif, telephone, personne, arrivee) VALUES (?, ?, ?, ?, ?, ?)' 
                );
                $stmt->execute([$nom, $prenom, $motif, $telephone, $personne, $arrivee]);
                $success = true;
                $message = 'Enregistrement réussi. Date et heure d’arrivée sauvegardées.';
                $nom = $prenom = $motif = $telephone = $personne = '';
                $dateArrival = date('Y-m-d H:i:s');
            }
        } elseif ($_POST['action'] === 'depart') {
            $id = sanitize($_POST['id'] ?? '');
            if ($id) {
                $departTime = date('Y-m-d H:i:s');
                $stmt = $pdo->prepare(
                    'UPDATE visites SET depart = ? WHERE id = ? AND depart IS NULL'
                );
                $stmt->execute([$departTime, $id]);
                if ($stmt->rowCount() > 0) {
                    $success = true;
                    $message = 'Départ enregistré.';
                } else {
                    $error = 'Impossible de marquer le départ. Le visiteur n’est peut-être plus présent.';
                }
            }
        }
    }
}

$page = sanitize($_GET['page'] ?? 'home');
$search = sanitize($_GET['search'] ?? '');
$visits = [];

if ($pdo) {
    if ($page === 'history' && $search !== '') {
        $searchTerm = '%' . strtolower($search) . '%';
        $stmt = $pdo->prepare(
            'SELECT * FROM visites WHERE LOWER(nom) LIKE ? OR LOWER(prenom) LIKE ? OR LOWER(telephone) LIKE ? ORDER BY arrivee DESC'
        );
        $stmt->execute([$searchTerm, $searchTerm, $searchTerm]);
    } else {
        $stmt = $pdo->query('SELECT * FROM visites ORDER BY arrivee DESC');
    }
    $visits = $stmt->fetchAll();
}

$totalVisits = count($visits);
$presentCount = 0;
foreach ($visits as $visit) {
    if (empty($visit['depart'])) {
        $presentCount++;
    }
}
$departedCount = $totalVisits - $presentCount;

$dateArrival = date('Y-m-d H:i:s');
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des entrées/sorties</title>
    <style>
        :root {
            color-scheme: dark;
            --bg: #081222;
            --surface: rgba(28, 41, 76, 0.94);
            --surface-strong: rgba(18, 34, 65, 0.98);
            --text: #f7fbff;
            --accent: #ffac33;
            --accent-strong: #ff5f7a;
            --border: rgba(255, 172, 51, 0.24);
            --muted: #b0c4dd;
            --shadow: 0 24px 70px rgba(0, 0, 0, 0.26);
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 0;
            min-height: 100vh;
            background: radial-gradient(circle at top left, rgba(255, 172, 51, 0.2), transparent 25%),
                        radial-gradient(circle at bottom right, rgba(255, 95, 122, 0.14), transparent 24%),
                        linear-gradient(180deg, #07111f 0%, #06101c 100%);
            color: var(--text);
            font-family: Inter, system-ui, sans-serif;
        }

        .container {
            width: min(96%, 1200px);
            margin: 32px auto;
            padding: 0;
            background: transparent;
        }

        .dashboard {
            display: grid;
            grid-template-columns: 290px minmax(0, 1fr);
            gap: 26px;
        }

        .sidebar {
            padding: 28px 24px;
            background: linear-gradient(180deg, rgba(18, 35, 74, 0.96), rgba(8, 20, 39, 0.96));
            border: 1px solid rgba(255, 172, 51, 0.2);
            border-radius: 30px;
            box-shadow: var(--shadow);
            display: flex;
            flex-direction: column;
            gap: 24px;
        }

        .sidebar h2 {
            margin: 0 0 8px;
            color: #f8fcff;
            font-size: 1.15rem;
        }

        .sidebar p {
            margin: 0;
            color: var(--muted);
            line-height: 1.6;
        }

        .sidebar nav {
            display: grid;
            gap: 12px;
        }

        .sidebar a {
            display: block;
            padding: 14px 16px;
            border-radius: 18px;
            color: var(--text);
            text-decoration: none;
            background: rgba(9, 18, 35, 0.9);
            border: 1px solid rgba(95, 226, 255, 0.12);
            transition: background 0.2s ease, transform 0.2s ease;
        }

        .sidebar a.active,
        .sidebar a:hover {
            background: rgba(255, 172, 51, 0.18);
            border-color: rgba(255, 172, 51, 0.26);
            transform: translateX(2px);
        }

        .sidebar .dashboard-cards {
            display: grid;
            gap: 14px;
        }

        .sidebar .card {
            padding: 18px 16px;
            border-radius: 20px;
            background: rgba(15, 28, 55, 0.92);
            border: 1px solid rgba(95, 226, 255, 0.12);
        }

        .sidebar .card strong {
            display: block;
            font-size: 1.6rem;
            color: #ffd05b;
            margin-bottom: 6px;
        }

        .main-panel {
            padding: 32px;
            background: linear-gradient(180deg, rgba(12, 24, 46, 0.96), rgba(6, 14, 28, 0.96));
            border: 1px solid rgba(255, 172, 51, 0.16);
            border-radius: 30px;
            box-shadow: var(--shadow);
        }

        .panel-header {
            display: flex;
            justify-content: space-between;
            gap: 20px;
            align-items: flex-start;
            margin-bottom: 30px;
        }

        .panel-header .subtitle {
            color: var(--muted);
            font-size: 0.95rem;
        }

        .panel-header .badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 16px;
            background: rgba(95, 226, 255, 0.12);
            border-radius: 999px;
            color: var(--accent);
            font-weight: 700;
            border: 1px solid rgba(95, 226, 255, 0.16);
        }

        .page-nav { display: none; }

        .page-nav a:hover {
            transform: translateY(-1px);
            background: rgba(95, 226, 255, 0.08);
        }

        h1 {
            margin-top: 0;
            color: #f8fcff;
            letter-spacing: -0.04em;
        }

        label {
            display: block;
            margin: 18px 0 10px;
            color: var(--muted);
            font-size: 0.95rem;
            text-transform: uppercase;
            letter-spacing: 0.12em;
        }

        input[type="text"], input[type="tel"], textarea {
            width: 100%;
            padding: 16px 18px;
            border: 1px solid rgba(95, 226, 255, 0.18);
            border-radius: 18px;
            background: rgba(12, 22, 44, 0.9);
            color: var(--text);
            outline: none;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }

        input[type="text"]:focus,
        input[type="tel"]:focus,
        textarea:focus {
            border-color: var(--accent-strong);
            box-shadow: 0 0 0 4px rgba(95, 226, 255, 0.08);
        }

        textarea {
            min-height: 110px;
            resize: vertical;
        }

        .actions {
            margin-top: 28px;
        }

        button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            background: linear-gradient(135deg, #ffb84d, #ff5f7a);
            color: #08121f;
            border: none;
            border-radius: 16px;
            padding: 14px 22px;
            font-weight: 700;
            cursor: pointer;
            transition: transform 0.2s ease, filter 0.2s ease;
            box-shadow: 0 18px 50px rgba(255, 95, 122, 0.24);
        }

        button:hover {
            transform: translateY(-2px);
            filter: brightness(1.08);
        }

        .message {
            margin: 20px 0;
            padding: 16px 18px;
            border-radius: 20px;
            font-size: 0.98rem;
            line-height: 1.5;
        }

        .success {
            background: rgba(41, 155, 84, 0.12);
            color: #a7f7c4;
            border: 1px solid rgba(41, 155, 84, 0.25);
        }

        .error {
            background: rgba(225, 57, 94, 0.12);
            color: #ffb3c9;
            border: 1px solid rgba(225, 57, 94, 0.25);
        }

        .field-note {
            margin-top: 8px;
            font-size: 0.92rem;
            color: #8ea7c4;
        }

        .search-form {
            margin-bottom: 26px;
            padding: 20px;
            border: 1px solid rgba(95, 226, 255, 0.13);
            border-radius: 22px;
            background: rgba(10, 18, 34, 0.85);
        }

        .search-form label {
            margin-bottom: 12px;
        }

        .search-form input {
            margin-bottom: 16px;
        }

        table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            margin-top: 20px;
            background: rgba(10, 18, 34, 0.72);
            border: 1px solid rgba(95, 226, 255, 0.15);
            border-radius: 20px;
            overflow: hidden;
        }

        th, td {
            text-align: left;
            padding: 16px 18px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.06);
            color: #d6e4ff;
        }

        th {
            background: rgba(13, 24, 43, 0.95);
            font-weight: 700;
            color: #c0d4ff;
            text-transform: uppercase;
            letter-spacing: 0.08em;
        }

        tr:nth-child(even) {
            background: rgba(255, 255, 255, 0.03);
        }

        tr:hover td {
            background: rgba(95, 226, 255, 0.08);
        }

        ul {
            list-style: none;
            padding: 0;
            margin: 0;
        }

        li {
            margin-bottom: 18px;
            padding: 18px 20px;
            border-radius: 20px;
            background: rgba(12, 22, 44, 0.88);
            border: 1px solid rgba(95, 226, 255, 0.15);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }

        li form {
            margin: 0;
        }

        .visiteur-info {
            display: grid;
            gap: 6px;
            color: #d7e5ff;
        }

        .visiteur-info span {
            display: block;
            font-size: 0.95rem;
            color: #a8bbd9;
        }

        @media (max-width: 820px) {
            .container { padding: 24px; }
            th, td { padding: 14px 12px; }
            button { width: 100%; }
            .page-nav { justify-content: center; }
            li { flex-direction: column; align-items: flex-start; }
        }
    </style>
</head>
<body>
<div class="container">
    <div class="dashboard">
        <aside class="sidebar">
            <div>
                <h2>Tableau de bord</h2>
                <p>Suivez les visites en temps réel et accédez à l’historique.</p>
            </div>
            <nav>
                <a href="?" class="<?php echo $page === 'home' ? 'active' : ''; ?>">Accueil</a>
                <a href="?page=history" class="<?php echo $page === 'history' ? 'active' : ''; ?>">Historique</a>
            </nav>
            <div class="dashboard-cards">
                <div class="card">
                    <strong><?php echo $totalVisits; ?></strong>
                    Visites totales
                </div>
                <div class="card">
                    <strong><?php echo $presentCount; ?></strong>
                    Visiteurs présents
                </div>
                <div class="card">
                    <strong><?php echo $departedCount; ?></strong>
                    Départs enregistrés
                </div>
            </div>
        </aside>

        <main class="main-panel">
            <div class="panel-header">
                <div>
                    <h1><?php echo $page === 'history' ? 'Historique des visites' : 'Enregistrement visiteur'; ?></h1>
                    <div class="subtitle">Gestion moderne des entrées et sorties</div>
                </div>
            </div>

            <?php if ($page === 'history'): ?>

        <form method="get" action="" class="search-form">
            <input type="hidden" name="page" value="history">
            <label for="search">Rechercher par nom ou numéro</label>
            <input type="text" id="search" name="search" value="<?php echo $search; ?>" placeholder="Nom, prénom ou téléphone">
            <div class="actions">
                <button type="submit">Rechercher</button>
            </div>
        </form>

        <?php if (!$visits): ?>
            <p>Aucun historique de visite disponible.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Nom</th>
                        <th>Téléphone</th>
                        <th>Arrivée</th>
                        <th>Départ</th>
                        <th>Motif / Personne</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $found = false;
                    foreach ($visits as $data) {
                        $found = true;
                        echo '<tr>' .
                             '<td>' . htmlspecialchars($data['nom'] . ' ' . $data['prenom']) . '</td>' .
                             '<td>' . htmlspecialchars($data['telephone']) . '</td>' .
                             '<td>' . htmlspecialchars($data['arrivee']) . '</td>' .
                             '<td>' . htmlspecialchars($data['depart'] ?: 'En cours') . '</td>' .
                             '<td>' . htmlspecialchars($data['motif'] . ' / ' . $data['personne']) . '</td>' .
                             '</tr>';
                    }
                    if (!$found) {
                        echo '<tr><td colspan="5">Aucun visiteur trouvé pour cette recherche.</td></tr>';
                    }
                    ?>
                </tbody>
            </table>
        <?php endif; ?>

    <?php else: ?>
        <?php if ($error): ?>
            <div class="message error"><?php echo $error; ?></div>
        <?php elseif ($success): ?>
            <div class="message success"><?php echo $message; ?></div>
        <?php endif; ?>

        <form method="post" action="">
            <input type="hidden" name="action" value="arrival">
            <label for="nom">Nom</label>
            <input type="text" id="nom" name="nom" value="<?php echo $nom ?? ''; ?>" pattern="[A-Za-zÀ-ÖØ-öø-ÿ ]+" title="Lettres et espaces seulement" required>

            <label for="prenom">Prénom</label>
            <input type="text" id="prenom" name="prenom" value="<?php echo $prenom ?? ''; ?>" pattern="[A-Za-zÀ-ÖØ-öø-ÿ ]+" title="Lettres et espaces seulement" required>

            <label for="motif">Motif de la visite</label>
            <select id="motif" name="motif" required>
                <option value="" disabled <?php echo empty($motif) ? 'selected' : ''; ?>>Choisir un motif</option>
                <option value="RDV" <?php echo ($motif ?? '') === 'RDV' ? 'selected' : ''; ?>>RDV</option>
                <option value="LIVRAISONS" <?php echo ($motif ?? '') === 'LIVRAISONS' ? 'selected' : ''; ?>>LIVRAISONS</option>
                <option value="Entretiens" <?php echo ($motif ?? '') === 'Entretiens' ? 'selected' : ''; ?>>Entretiens</option>
            </select>

            <label for="telephone">Numéro de téléphone</label>
            <input type="tel" id="telephone" name="telephone" value="<?php echo $telephone ?? ''; ?>" pattern="^\+226[0-9]{8}$" placeholder="+22612345678" required>
            <div class="field-note">Format accepté : +226 suivi de 8 chiffres.</div>

            <label for="personne">Personne à rencontrer</label>
            <input type="text" id="personne" name="personne" value="<?php echo $personne ?? ''; ?>" pattern="[A-Za-zÀ-ÖØ-öø-ÿ ]+" title="Lettres et espaces seulement" required>

            <label for="arrivee">Date et heure d’arrivée</label>
            <input type="text" id="arrivee" name="arrivee" value="<?php echo $dateArrival; ?>" readonly>
            <div class="field-note">Cette valeur est générée automatiquement lors de l’ouverture du formulaire.</div>

            <div class="actions">
                <button type="submit">Enregistrer l’arrivée</button>
            </div>
        </form>

        <h2>Visiteurs présents</h2>
        <?php
        $hasVisitors = false;
        foreach ($visits as $data) {
            if (empty($data['depart'])) {
                if (!$hasVisitors) {
                    echo '<ul>';
                    $hasVisitors = true;
                }
                echo '<li>' . htmlspecialchars($data['nom']) . ' ' . htmlspecialchars($data['prenom']) . ' - Arrivée: ' . htmlspecialchars($data['arrivee']) . '
                    <form method="post" action="" style="display:inline; margin-left: 10px;">
                        <input type="hidden" name="action" value="depart">
                        <input type="hidden" name="id" value="' . htmlspecialchars($data['id']) . '">
                        <button type="submit">Marquer le départ</button>
                    </form>
                </li>';
            }
        }
        if ($hasVisitors) {
            echo '</ul>';
        } else {
            echo '<p>Aucun visiteur présent.</p>';
        }
        ?>
    <?php endif; ?>
        </main>
    </div>
</div>
</body>
</html>
