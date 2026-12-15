Your `index.php` code is structurally correct. However, there is a **database configuration file path mismatch**.

## **1. Identified issue**

| Parameter             | Current configuration   | Status        |
| --------------------- | ----------------------- | ------------- |
| Web server private IP | `172.31.26.207`         | Correct       |
| DB server private IP  | `172.31.5.20`           | Verify        |
| Database              | `university`            | Verify        |
| Table                 | `student`               | Verify        |
| MySQL user            | `student_reader`        | Verify        |
| MySQL port            | `3306`                  | Verify        |
| Configuration file    | `db-config.example.php` | Path mismatch |

Your `index.php` expects:

```
$config = require '/etc/university-db.php';
```

But your configuration file is located at:

```
/var/www/html/db-config.example.php
```

## **2. Configure web server**

Execute on **Web Server (172.31.26.207)**.

### **Copy configuration file**

```
sudo cp /var/www/html/db-config.example.php /etc/university-db.php

sudo chown root:www-data /etc/university-db.php

sudo chmod 640 /etc/university-db.php
```

### **Install required packages**

```
sudo apt update
sudo apt install apache2 php php-mysql mysql-client -y
```

### **Verify PHP MySQL extension**

```
php -m | grep mysqli
```

### **Check PHP syntax**

```
php -l /var/www/html/index.php
php -l /etc/university-db.php
```

### **Restart Apache**

```
sudo systemctl restart apache2
```

## **3. Configure DB server**

Execute on **DB Server (172.31.5.20)**.

```
sudo systemctl status mysql
```

### **Configure MySQL remote connectivity**

```
sudo nano /etc/mysql/mysql.conf.d/mysqld.cnf
```

Change:

```
bind-address = 127.0.0.1
```

To:

```
bind-address = 172.31.5.20
```

Restart MySQL:

```
sudo systemctl restart mysql
```

Verify port:

```
sudo ss -lntp | grep 3306
```

### **Configure database user**

```
sudo mysql
```

```
CREATE USER IF NOT EXISTS
'student_reader'@'172.31.26.207'
IDENTIFIED BY 'Password123';

ALTER USER 'student_reader'@'172.31.26.207'
IDENTIFIED BY 'Password123';

GRANT SELECT ON university.student
TO 'student_reader'@'172.31.26.207';

SHOW GRANTS FOR 'student_reader'@'172.31.26.207';
```

### **Verify database and table**

```
SHOW DATABASES;

USE university;

SHOW TABLES;

DESCRIBE student;

SELECT * FROM student;

EXIT;
```

## **4. Configure AWS security groups**

| Server     | Inbound port | Source                            |
| ---------- | ------------ | --------------------------------- |
| Web Server | 22           | My IP                             |
| Web Server | 80           | `0.0.0.0/0`                       |
| Web Server | 443          | `0.0.0.0/0` (if HTTPS configured) |
| DB Server  | 22           | Web Server SG                     |
| DB Server  | 3306         | Web Server SG                     |

**Do not expose MySQL port 3306 publicly.**

Two-tier architecture using private IP communication.

## **5. Test connectivity from web server**

### **Check port connectivity**

```
nc -zv -w 5 172.31.5.20 3306
```

### **Test MySQL login**

```
mysql -h 172.31.5.20 -u student_reader -p university
```

Enter the configured password.

```
SELECT * FROM student;
```

If this works, your database connectivity and credentials are correct.

## **6. Check Apache error logs**

If the website still displays *The student directory is temporarily unavailable*, execute:

```
sudo tail -f /var/log/apache2/error.log
```

For temporary debugging, replace:

```
error_log('University directory unavailable: ' . get_class($exception));
```

With:

```
error_log('Database Error: ' . $exception->getMessage());
```

This records the actual error in the server logs without displaying it publicly.

## **7. Common errors**

| Error                  | Solution                                |
| ---------------------- | --------------------------------------- |
| Failed to open stream  | Correct configuration file path         |
| Permission denied      | Check configuration file permissions    |
| Class mysqli not found | Install `php-mysql`                     |
| Connection timed out   | Check SG, NACL and routing              |
| Connection refused     | Check MySQL service and bind-address    |
| Access denied for user | Check MySQL credentials and host grants |
| Unknown database       | Create `university` database            |
| Unknown column         | Verify table schema                     |

## **8. Security improvements**

- Remove the example configuration file containing credentials from the public web directory after copying it.
- Replace `Password123` with a strong password.
- Retain read-only `SELECT` permissions.
- Use authentication before displaying real student records containing emails and phone numbers.

**Important:** A NAT Gateway is required for direct outbound internet access from your private DB subnet in the previously discussed architecture, but it is not required for private Web Server-to-DB Server communication within the same VPC.

Start with **Step 2 (configuration file)** and **Step 5 (connectivity testing)**. These are the quickest ways to identify the issue. I have reviewed the supplied code, but the actual MySQL configuration and server connectivity remain unverified.
