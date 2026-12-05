"""Lance XPLab sur des données fictives et une instance MariaDB isolée."""
import argparse
from http.client import HTTPConnection, HTTPException
import json
import os
from pathlib import Path
import re
import secrets
import socket
import subprocess
import tempfile
import time
import webbrowser


APP = Path(__file__).resolve().parents[1]
OUTILS = APP / "outils"  # PHP et MariaDB portables (non versionnés)
WEB_PORT = 8766
DEMO_NOTICE = (
    "Étude fictive destinée à tester le parcours XPLab. Aucune session réelle ne sera organisée.\n\n"
    "La démonstration enregistre le choix du créneau, la version de la notice, l’heure et l’adresse "
    "de connexion dans une base locale. Ces données de test sont supprimées à l’arrêt de la démonstration."
)


def free_port(port=0):
    with socket.socket() as server:
        server.setsockopt(socket.SOL_SOCKET, socket.SO_EXCLUSIVEADDRUSE, 1)
        server.bind(("127.0.0.1", port))
        return server.getsockname()[1]


def run():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--php", type=Path, default=OUTILS / "php/php.exe")
    parser.add_argument("--mariadb", type=Path, default=OUTILS / "mariadb/bin")
    parser.add_argument("--port", type=int, help="Port web explicite, 0 pour en choisir un libre.")
    parser.add_argument("--no-browser", action="store_true", help="N’ouvre pas le navigateur au démarrage.")
    parser.add_argument("--smoke-test", action="store_true", help="Vérifie que le portail répond, puis arrête la démo.")
    args = parser.parse_args()
    php = args.php.resolve()
    maria = args.mariadb.resolve()
    if not php.is_file() or not (maria / "mysql_install_db.exe").is_file():
        parser.error("PHP ou MariaDB introuvable : place-les dans outils/php et outils/mariadb, "
                     "ou indique php.exe et le dossier bin de MariaDB avec --php et --mariadb.")
    if args.port is not None and not 0 <= args.port <= 65535:
        parser.error("Le port doit être compris entre 0 et 65535.")
    try:
        web_port = free_port(WEB_PORT if args.port is None else args.port)
    except OSError as error:
        if args.port is not None:
            raise RuntimeError(f"Impossible d’utiliser le port {args.port}. Choisis un autre port ou relance sans --port.") from error
        web_port = free_port()
        print(f"L’adresse habituelle est occupée. La démonstration va démarrer sur le port {web_port}.", flush=True)
    with tempfile.TemporaryDirectory(prefix=f"xplab-{web_port}-") as directory:
        start(web_port, php, maria, Path(directory), open_browser=not args.no_browser, smoke_test=args.smoke_test)


def wait_for_web(web, port, instance):
    deadline = time.monotonic() + 10
    while time.monotonic() < deadline and web.poll() is None:
        connection = HTTPConnection("127.0.0.1", port, timeout=1)
        try:
            connection.request("HEAD", "/index.php")
            response = connection.getresponse()
            if response.status == 200 and response.getheader("X-XPLab-Demo") == instance:
                return
        except (OSError, HTTPException):
            pass
        finally:
            connection.close()
        time.sleep(0.15)
    raise RuntimeError("Le portail de cette démonstration n’a pas démarré. Relance le lanceur.")


def write_demo_notices(documents, studies):
    for row in studies.splitlines():
        study, version = row.split("\t")
        if int(study) < 1 or not re.fullmatch(r"[a-zA-Z0-9_-]{1,30}", version):
            raise RuntimeError(f"Version de notice de démonstration invalide pour l’étude {study}.")
        notice = documents / "consentements" / str(int(study)) / f"{version}.txt"
        notice.parent.mkdir(parents=True, exist_ok=True)
        try:
            with notice.open("x", encoding="utf-8") as stream:
                stream.write(DEMO_NOTICE)
        except FileExistsError:
            pass  # Une preuve de consentement peut déjà référencer cette version.


def demo_pdf(title):
    """PDF minimal d'une page (protocole fictif), avec une table xref correcte."""
    text = title.encode("ascii", "replace").replace(b"\\", b"").replace(b"(", b"").replace(b")", b"")
    stream = (b"BT /F1 18 Tf 72 760 Td (" + text + b") Tj ET\n"
              b"BT /F1 11 Tf 72 730 Td (Document fictif de la demonstration XPLab - aucune donnee reelle.) Tj ET\n")
    objects = [
        b"<< /Type /Catalog /Pages 2 0 R >>",
        b"<< /Type /Pages /Kids [3 0 R] /Count 1 >>",
        b"<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R"
        b" /Resources << /Font << /F1 5 0 R >> >> >>",
        b"<< /Length " + str(len(stream)).encode() + b" >>\nstream\n" + stream + b"endstream",
        b"<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>",
    ]
    out = bytearray(b"%PDF-1.4\n")
    offsets = []
    for number, body in enumerate(objects, start=1):
        offsets.append(len(out))
        out += f"{number} 0 obj\n".encode() + body + b"\nendobj\n"
    xref = len(out)
    out += f"xref\n0 {len(objects) + 1}\n0000000000 65535 f \n".encode()
    out += b"".join(f"{offset:010d} 00000 n \n".encode() for offset in offsets)
    out += f"trailer\n<< /Size {len(objects) + 1} /Root 1 0 R >>\nstartxref\n{xref}\n%%EOF\n".encode()
    return bytes(out)


def write_demo_protocols(documents, rows):
    """Crée les protocoles référencés par le jeu d'essai du rendu BDD (fichiers absents du dépôt)."""
    for row in rows.splitlines():
        path, title = row.split("\t", 1)
        if not re.fullmatch(r"etudes/[0-9]{1,6}/[a-z0-9_-]{1,60}\.pdf", path):
            raise RuntimeError(f"Chemin de protocole de démonstration invalide : {path}")
        target = documents / path
        target.parent.mkdir(parents=True, exist_ok=True)
        if not target.exists():
            target.write_bytes(demo_pdf(title))


def start(web_port, php, maria, runtime, *, open_browser, smoke_test):
    data = runtime / "data"
    db_port = free_port()
    password = secrets.token_hex(20)
    client_config = runtime / "client.ini"
    client_config.write_text(
        f"[client]\nhost=127.0.0.1\nport={db_port}\nuser=root\npassword={password}\n"
        "protocol=tcp\ndefault-character-set=utf8mb4\n",
        encoding="ascii",
    )
    subprocess.run(
        [maria / "mysql_install_db.exe", f"--datadir={data}", f"--password={password}"],
        check=True, capture_output=True, timeout=60,
    )
    client = [maria / "mysql.exe", f"--defaults-file={client_config}"]
    with (runtime / "mariadb.log").open("wb") as log:
        server = subprocess.Popen(
            [maria / "mysqld.exe", "--no-defaults", f"--basedir={maria.parent}", f"--datadir={data}",
             f"--port={db_port}", "--bind-address=127.0.0.1", "--innodb-buffer-pool-size=32M",
             "--innodb-flush-log-at-trx-commit=2", "--key-buffer-size=8M", "--aria-pagecache-buffer-size=8M", "--max-connections=30",
             "--table-open-cache=128", "--console"],
            stdout=log, stderr=log, creationflags=subprocess.CREATE_NO_WINDOW,
        )
        try:
            for _ in range(40):
                probe = subprocess.run(client + ["--connect-timeout=1", "-e", "SELECT 1"],
                                       capture_output=True, timeout=4)
                if probe.returncode == 0:
                    break
                if server.poll() is not None:
                    raise RuntimeError("L'instance MariaDB locale s'est arrêtée.")
                time.sleep(0.25)
            else:
                raise RuntimeError("L'instance MariaDB locale ne répond pas.")

            for filename in ["1_creation.sql", "2_insertion.sql", "3_exploitation.sql"]:
                with (APP / "bdd/rendu" / filename).open("rb") as sql:
                    subprocess.run(client, stdin=sql, stdout=subprocess.DEVNULL, check=True, timeout=30)
            documents = runtime / "documents"
            documents.mkdir()

            config = runtime / "config.php"
            parametres = runtime / "parametres.json"  # page Paramètres du gestionnaire
            settings = {
                "dsn": f"mysql:host=127.0.0.1;port={db_port};dbname=XPLab_SAE3;charset=utf8mb4",
                "db_user": "root", "db_password": password, "documents": documents.as_posix(), "dev": True,
                "settings_file": parametres.as_posix(),
                "demo_profile_key": secrets.token_hex(32),
            }
            raw = json.dumps(settings, ensure_ascii=False).replace("'", "\\'")
            config.write_text(f"<?php return json_decode('{raw}', true, 512, JSON_THROW_ON_ERROR);", encoding="utf-8")
            sessions = runtime / "sessions"
            sessions.mkdir()
            upload_temp = runtime / "uploads"
            upload_temp.mkdir()
            env = os.environ | {"XPLAB_CONFIG": str(config), "XPLAB_DEMO_INSTANCE": runtime.name}
            php_options = [php, "-n", "-d", f'extension_dir="{php.parent / "ext"}"', "-d", "extension=pdo_mysql"]
            if (php.parent / "ext/php_zip.dll").is_file():
                php_options += ["-d", "extension=zip"]
            subprocess.run(php_options + [APP / "scripts/migrer.php"], env=env, check=True, timeout=60)
            with (APP / "bdd/donnees_demo.sql").open("rb") as sql:
                subprocess.run(client, stdin=sql, stdout=subprocess.DEVNULL, check=True, timeout=30)
            studies = subprocess.check_output(client + [
                "--batch", "--skip-column-names", "--database=XPLab_SAE3", "-e",
                "SELECT id_experimentation, version_consentement FROM Experimentation",
            ], text=True, encoding="utf-8", timeout=10)
            write_demo_notices(documents, studies)
            protocols = subprocess.check_output(client + [
                "--batch", "--skip-column-names", "--database=XPLab_SAE3", "-e",
                "SELECT chemin_stockage, titre FROM Document WHERE type_document = 'PROTOCOLE'"
                " AND empreinte IS NULL AND chemin_stockage LIKE 'etudes/%.pdf'",
            ], text=True, encoding="utf-8", timeout=10)
            write_demo_protocols(documents, protocols)
            web = subprocess.Popen(
                php_options + ["-d", f'session.save_path="{sessions}"', "-d", f'upload_tmp_dir="{upload_temp}"',
                               "-d", "upload_max_filesize=8M", "-d", "post_max_size=10M",
                               "-S", f"127.0.0.1:{web_port}", "-t", APP / "public"],
                env=env,
            )
            try:
                wait_for_web(web, web_port, runtime.name)
                if smoke_test:
                    print("XPLab répond sur HTTP. Arrêt de la démonstration de test.", flush=True)
                    return
                address = f"http://127.0.0.1:{web_port}/"
                print(f"XPLab est prêt. Ouvre {address}", flush=True)
                if open_browser:
                    try:
                        webbrowser.open(address, new=2)
                    except (OSError, webbrowser.Error):
                        pass  # L’adresse reste disponible dans la fenêtre du lanceur.
                next_maintenance = time.monotonic() + 60
                while (exit_code := web.poll()) is None:
                    if server.poll() is not None or not config.is_file() or not sessions.is_dir():
                        raise RuntimeError("La base ou le stockage des sessions a disparu. Relance la démonstration.")
                    if time.monotonic() >= next_maintenance:
                        try:
                            maintenance = subprocess.run(php_options + [APP / "scripts/nettoyer_journaux.php"], env=env,
                                                         capture_output=True, timeout=12, creationflags=subprocess.CREATE_NO_WINDOW)
                            if maintenance.returncode != 0:
                                print("L’entretien périodique local a échoué.", flush=True)
                        except (OSError, subprocess.TimeoutExpired):
                            print("L’entretien périodique local a échoué.", flush=True)
                        next_maintenance = time.monotonic() + 60
                    time.sleep(0.5)
                if exit_code != 0:
                    raise RuntimeError(f"Le serveur web s'est arrêté (code {exit_code}).")
            finally:
                if web.poll() is None:
                    web.terminate()
                    web.wait(timeout=10)
        finally:
            try:
                if server.poll() is None and client_config.is_file():
                    subprocess.run([maria / "mysqladmin.exe", f"--defaults-file={client_config}", "shutdown"],
                                   capture_output=True, timeout=10)
                elif server.poll() is None:
                    server.terminate()
            except (OSError, subprocess.TimeoutExpired):
                if server.poll() is None:
                    server.terminate()
            if server.poll() is None:
                try:
                    server.wait(timeout=10)
                except subprocess.TimeoutExpired:
                    server.terminate()
                    server.wait(timeout=10)


if __name__ == "__main__":
    try:
        run()
    except KeyboardInterrupt:
        pass
    except RuntimeError as error:
        print(error)
        raise SystemExit(1)
