# Operational Runbook: Database & Asset Backup & Recovery

All commands below use the container's runtime `$MYSQL_ROOT_PASSWORD` from `.env` so credentials are never hardcoded or exposed in shell history.

## 1. Database Backup (Snapshot via mysqldump)

To create a timestamped SQL dump of `db_my_coder`:

```bash
mkdir -p backups
TIMESTAMP=$(date +"%Y%m%d_%H%M%S")
docker compose exec -T mysql sh -c 'mysqldump -u root -p"$MYSQL_ROOT_PASSWORD" db_my_coder' > "backups/my_coder_backup_${TIMESTAMP}.sql"
echo "Backup created: backups/my_coder_backup_${TIMESTAMP}.sql"
```

---

## 2. Database Restore

To restore from an existing SQL dump:

```bash
BACKUP_FILE="backups/my_coder_backup_YYYYMMDD_HHMMSS.sql"

# Pipe SQL dump into the container
cat "$BACKUP_FILE" | docker compose exec -T mysql sh -c 'mysql -u root -p"$MYSQL_ROOT_PASSWORD" db_my_coder'

# Re-run migrations to ensure schema currency
docker compose exec -T coder-webapp php spark migrate --all
```

---

## 3. Uploaded Assets & `.env` Backup

User avatars are stored in `public/uploads/avatars/`. Always back up your `.env` securely offline as well — losing `encryption.key` makes stored user API keys undecryptable.

```bash
# Archive avatars
TIMESTAMP=$(date +"%Y%m%d_%H%M%S")
tar -czvf "backups/avatars_${TIMESTAMP}.tar.gz" public/uploads/avatars/

# Restore avatars
tar -xzvf "backups/avatars_YYYYMMDD_HHMMSS.tar.gz" -C .
```
