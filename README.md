# Linux Web and Database Lab on Azure

Deploy a read-only university student directory on two Ubuntu VMs. Apache serves the PHP page on the web VM. PHP queries MySQL over the Azure virtual network using the database VM's private IP.

| VM | Software | Example private IP | Public IP |
| --- | --- | --- | --- |
| Web | Apache and PHP | `10.0.1.4` | Yes |
| Database | MySQL | `10.0.2.4` | None |

Use Ubuntu 24.04 LTS, two subnets in the same VNet, and static private IP assignments on the Azure network interfaces. Replace the example addresses throughout. Use Azure Bastion or SSH through the web VM to manage the database VM. The database VM also needs outbound access to install Ubuntu packages.

## 1. Configure Azure networking

| Destination | Source | TCP port | Action | Example NSG priority |
| --- | --- | --- | --- | --- |
| Web VM | Your public IP (/32) | 22, 80 | Allow | 100–110 |
| Database VM | Web VM private IP (/32) | 3306 | Allow | 100 |
| Database VM | Any | 3306 | Deny | 110 |
| Database VM | Bastion subnet or web VM private IP (/32) | 22 | Allow | 120 |
| Database VM | Any | 22 | Deny | 130 |

The explicit database NSG deny rules override Azure's default inbound VNet allow rule for MySQL and SSH connections from other addresses. Check effective rules if NSGs apply at both subnet and NIC level.

For SSH via the web VM from your workstation:

```bash
ssh -J azureuser@WEB_PUBLIC_IP azureuser@10.0.2.4
```

## 2. Set up MySQL on the database VM

```bash
sudo apt update
sudo apt install -y git mysql-server
git clone https://github.com/atulkamble/linux-web-db-project.git
cd linux-web-db-project
sudo systemctl enable --now mysql
sudo mysql < database/setup.sql
```

Edit `/etc/mysql/mysql.conf.d/mysqld.cnf` and set `bind-address = 10.0.2.4` in the `[mysqld]` section. Restart MySQL and confirm it listens on the VM's private IP:

```bash
sudo systemctl restart mysql
sudo ss -ltn 'sport = :3306'
sudo mysql
```

Run the following in the MySQL shell. Replace the IP with the web VM's private IP and choose a unique lab password.

```sql
CREATE USER 'student_reader'@'10.0.1.4' IDENTIFIED BY 'REPLACE_WITH_YOUR_LAB_PASSWORD';
GRANT SELECT ON university.student TO 'student_reader'@'10.0.1.4';
SELECT student_id, first_name, last_name FROM university.student ORDER BY student_id;
EXIT;
```

On a VM set up using the earlier instructions, switch the app to the new account and then remove the old wildcard account if it was created for this lab:

```sql
DROP USER IF EXISTS 'studentuser'@'%';
```

## 3. Deploy the PHP page on the web VM

```bash
sudo apt update
sudo apt install -y git apache2 libapache2-mod-php php-mysql mysql-client
git clone https://github.com/atulkamble/linux-web-db-project.git
cd linux-web-db-project
mysql --host=10.0.2.4 --user=student_reader --password university \
  --execute='SELECT COUNT(*) AS students FROM student;'
```

Use the password from step 2 when prompted. Install the configuration outside Apache's document root and edit it with the same password and database private IP. If your password contains an apostrophe or a backslash, escape it in the PHP single-quoted string.

```bash
sudo install -o root -g www-data -m 0640 web/db-config.example.php /etc/university-db.php
sudoedit /etc/university-db.php
sudo php -l /etc/university-db.php
sudo install -m 0644 web/index.php /var/www/html/index.php
sudo systemctl enable --now apache2
curl -fsS http://localhost/index.php
```

Open `http://WEB_PUBLIC_IP/index.php` to view the three sample records. If you previously followed the old lab, remove its credential-bearing `/var/www/html/db.php` after confirming the new page works. Use sample records for this HTTP lab.

## 4. Troubleshoot

| Symptom | Check |
| --- | --- |
| MySQL connection times out | Check the private IPs, MySQL listener, and effective NSG rules on TCP 3306. |
| MySQL denies access | Check the account's host against the web VM's private IP and verify the password. |
| Page returns HTTP 503 | Run the MySQL client test from the web VM and inspect `sudo tail /var/log/apache2/error.log`. |
| Apache welcome page appears | Open `/index.php` directly. |

The schema and sample data are in [database/setup.sql](database/setup.sql). To practice deleting a sample row, connect on the database VM with `sudo mysql` and run `DELETE FROM university.student WHERE student_id = 2;` before refreshing the page.
