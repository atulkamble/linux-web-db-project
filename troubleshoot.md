# Troubleshooting the AWS lab

| Symptom | What to check |
|---|---|
| SSH times out | Check the current web public IP and My IP rule. On db allow SSH from web-sg. |
| apt fails on db | Check VPC DNS and private subnet default route to the available NAT gateway. |
| MySQL times out | On db run `sudo ss -ltn 'sport = :3306'`. Expect the db private IP. Check db-sg allows TCP 3306 from web-sg. |
| Access denied | On db run `sudo mysql -e "SHOW GRANTS FOR 'student_app'@'10.0.1.10';"`. Verify the web private IP and password. |
| HTTP 503 | On web run `sudo tail -n 30 /var/log/apache2/error.log`, `sudo -u www-data php -l /etc/university-db.php` and repeat the MySQL client test. |
| Apache welcome page | Use the full URL including `/index.php`. Keep the SSH tunnel open. |
| Session expired | Reload the page and submit again. |

## Upgrading an existing lab

Keep the existing student table. Skip the seed import. Use the actual private addresses throughout the [README](README.md). Create student_app with the four grants in step 5. The old student_reader account cannot save changes.

Use PHP 8.2+ with mysqli and mbstring. In an existing checkout run `git pull --ff-only` instead of cloning. Back up any existing config outside the web root before replacing it. Update host, user and password in `/etc/university-db.php`. Install only index.php under Apache. Remove any old credential files from the document root and rotate exposed passwords. Close public HTTP access before deploying the writable page.
