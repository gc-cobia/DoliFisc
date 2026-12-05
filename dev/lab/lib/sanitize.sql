-- Neutralise une base de production importée dans le lab (dev/lab/up.sh --import).
-- __P__ est remplacé par le préfixe des tables. Exécuté avant le premier démarrage du serveur web.

-- E-mails et SMS coupés
DELETE FROM __P__const WHERE name IN ('MAIN_DISABLE_ALL_MAILS', 'MAIN_DISABLE_ALL_SMS');
INSERT INTO __P__const (name, value, type, visible, entity) VALUES
  ('MAIN_DISABLE_ALL_MAILS', '1', 'chaine', 0, 0), ('MAIN_DISABLE_ALL_SMS', '1', 'chaine', 0, 0);

-- Modules qui communiquent avec l'extérieur ou agissent seuls : désactivés
DELETE FROM __P__const WHERE name REGEXP
  '^MAIN_MODULE_(CRON|EMAILCOLLECTOR|OAUTH|OVH|QONTOSYNC|SIRENE|EINVOICING|NOTIFICATION|WEBPORTAL|WEBHOOK|API|SYSLOG)(_|$)';

-- Jetons, clés et mots de passe de services externes
DELETE FROM __P__const WHERE name REGEXP '^(OVH|QONTOSYNC_|SIRENE_|OAUTH_|MAIN_MAIL_SMTP|MAIN_MAIL_SENDMODE|EIDASSEALER_)'
  OR name IN ('CRON_KEY', 'DATABASE_PWD_ENCRYPTED')
  OR name REGEXP '(PASSWORD|_PWD|_PW|TOKEN|SECRET|API_?KEY)(_|$)' AND name NOT REGEXP '^(MAIN_SECURITY|USER_PASSWORD)';
DELETE FROM __P__oauth_token;
DELETE FROM __P__oauth_state;
UPDATE __P__cronjob SET status = 0;
UPDATE __P__emailcollector_emailcollector SET status = 0, login = NULL, password = NULL;

-- Aucun compte de production utilisable
UPDATE __P__user SET pass = NULL, pass_crypted = NULL, pass_temp = NULL, api_key = NULL;
