# SG Neptun Chat

WordPress-Plugin für sgnl.de: Chat unten rechts auf der Website.

1. Besucher stellen ihre Frage und geben ihre **E-Mail-Adresse** an (Pflicht, mit Einwilligung).
2. Der KI-Assistent **Neptun** (Claude) – als Meeresgott mit Dreizack unten rechts – antwortet sofort – ausschließlich aus den Inhalten der Website
   (alle Seiten, Beiträge, Ankündigungen und Termine sind indexiert) und mit Links zur Quelle.
3. Weiß der Assistent es nicht sicher, will der Besucher einen Menschen oder ist der Assistent nicht
   erreichbar, geht die Frage **ans Team**. Das Team wird per E-Mail benachrichtigt.
4. Das Team antwortet im **Dashboard → Chat**. Die Antwort erscheint live im Chat und kommt
   **per E-Mail** (Microsoft 365 über Graph, sonst WordPress-Mailversand) mit Link zurück in den Chat.

Ersetzt Chatwoot (das alte Plugin wird beim ersten Aufruf des Dashboards deaktiviert).

## Einrichtung

1. ZIP aus dem neuesten [Release](https://github.com/nicigrv/sgnl-wp-chat/releases) unter Plugins → Installieren →
   Plugin hochladen installieren und aktivieren. Updates kommen danach automatisch über Dashboard → Aktualisierungen.
2. **Chat → Einstellungen**
   - API-Schlüssel von console.anthropic.com (oder in der `wp-config.php`: `define( 'SGNL_CHAT_ANTHROPIC_KEY', '…' );`)
   - E-Mail: ab sgnl-core 1.21.0 zentral unter **Einstellungen → E-Mail-Versand** (gilt für die ganze Website). Ohne
     sgnl-core hier im Chat – Microsoft 365: Tenant-ID, Client-ID, Client-Secret (dieselbe App wie beim Anmeldeportal, Berechtigung
     **Mail.Send** als Anwendungsberechtigung mit Administratorzustimmung) – Absender ist standardmäßig `no-reply@sgnl.de`
   - „Benachrichtigung an“: wer bei neuen Anfragen eine Mail bekommt
3. „Test-E-Mail an mich“ und „Assistent ausprobieren“ nutzen.
4. Helfer, die nur antworten sollen: Rolle **Chat-Team** (Redakteure und Admins dürfen ohnehin).
5. Datenschutzerklärung um einen Abschnitt zum Chat ergänzen (KI-Assistent Claude von Anthropic,
   Speicherung der Gespräche, automatische Löschung nach 180 Tagen ohne neue Nachricht).

## Entwicklung

- Tests laufen auf GitHub Actions (`tests/run.php`, `tests/e2e/e2e.js`) in einer frischen WordPress-Installation
  mit Theme und sgnl-core; KI-Antworten und Mails werden dort simuliert. Screenshots liegen als Artefakt am Lauf.
- Neue Version: Versionsnummer in `sgnl-chat.php` (Kopf + `SGNL_CHAT_VERSION`) erhöhen und auf `main` pushen.
