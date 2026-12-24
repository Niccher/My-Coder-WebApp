# User Guide: Troubleshooting

Common issues and remediation steps:

### 1. Port 80 or 8080 Already in Use
- **Symptom**: `Error response from daemon: driver failed programming external connectivity on endpoint ... address already in use`.
- **Fix**: Check what process is occupying the port:
  ```bash
  sudo lsof -i :80
  sudo lsof -i :8080
  ```
  Terminate the process or change the port mapping in `docker-compose.yml`.

### 2. MySQL Health Check Failing
- **Symptom**: `coder-webapp` container waits indefinitely for MySQL.
- **Fix**: Check MySQL container logs in Dozzle (`http://localhost:8080`) or via CLI:
  ```bash
  docker compose logs mysql
  ```

### 3. Writable Directory Permission Denied
- **Symptom**: PHP error stating `Unable to write to cache/session directory`.
- **Fix**: Re-apply ownership inside the container:
  ```bash
  docker compose exec coder-webapp chown -R www-data:www-data /var/www/html/writable
  docker compose exec coder-webapp chmod -R 775 /var/www/html/writable
  ```

### 4. MySQL Authentication Error After Upgrading an Old Volume
- **Symptom**: `Access denied for user 'root'` after upgrading from an older release that used a static password.
- **Cause**: MySQL initializes the root password only on the first creation of the `coder-mysql-data` volume. If `.env` now has a newly generated `MYSQL_ROOT_PASSWORD`, it will not match the old volume.
- **Fix**: Either keep your original password in `.env` (`MYSQL_ROOT_PASSWORD` and `database.default.password`) or, for a fresh database reset, run `docker compose down -v && bash scripts/deploy.sh` (warning: destroys existing DB data).
