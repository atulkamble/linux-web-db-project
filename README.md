# Student Directory Project - Linux Web & DB Project

Deploy Apache and PHP and MySQL. Add, view, edit and delete student records in the browser App.
```
server | ubuntu | t3.medium | key.pem | SG: ssh, http, https, mysql
```
## Lab overview

| Component | Technology |
|---|---|
| Operating system | Ubuntu 24.04 LTS |
| Web server | Apache |
| Application | PHP |
| Database | MySQL |
| Database name | university |
| Table name | students |
| Database username | student |
| Lab password | Password@123 |

```
cd Downloads
chmod 400 "key.pem"
ssh -i "key.pem" ubuntu@ec2-54-146-241-30.compute-1.amazonaws.com
```
```
sudo apt update -y
sudo apt list --upgradable
sudo apt upgrade -y
sudo apt install git apache2 libapache2-mod-php php-mysql php-mbstring mysql-client netcat-openbsd -y 
sudo systemctl start apache2
sudo systemctl enable apache2
cd /var/www/html
sudo git clone https://github.com/atulkamble/linux-web-db-project.git
sudo mv linux-web-db-project/web/* /var/www/html/
sudo rm -rf linux-web-db-project
sudo rm index.html
```
```
http://54.146.241.30/
```
```
sudo apt install -y mysql-server git
sudo systemctl start mysql
sudo systemctl enable mysql
sudo ufw status
```
### Check Ubuntu firewall

```bash
sudo ufw status
```

If inactive, skip the next commands. If active, allow SSH and MySQL only from the web server:

```bash
sudo ufw allow from 10.0.1.10 to any port 22 proto tcp
sudo ufw allow from 10.0.1.10 to any port 3306 proto tcp
sudo ufw reload
sudo ufw status
```
### Configure MySQL bind address
```
sudo nano /etc/mysql/mysql.conf.d/mysqld.cnf
```
```
bind-address = 172.31.27.63
```
```
sudo systemctl restart mysql
sudo systemctl status mysql --no-pager
sudo ss -lntp | grep 3306
```
```
sudo mysql
```
```
SHOW DATABASES;

CREATE DATABASE IF NOT EXISTS university CHARACTER SET utf8mb4;

USE university;

SHOW TABLES;

CREATE TABLE IF NOT EXISTS students (
    student_id INT PRIMARY KEY AUTO_INCREMENT,
    first_name VARCHAR(50),
    last_name VARCHAR(50),
    age INT,
    gender VARCHAR(10),
    department VARCHAR(50),
    email VARCHAR(100),
    phone VARCHAR(15),
    city VARCHAR(50),
    admission_date DATE
);

SHOW TABLES;

SELECT *from students;

INSERT INTO students
(student_id,first_name,last_name,age,gender,department,email,phone,city,admission_date)
VALUES
(1,'Atul','Kamble',24,'Male','Computer Science','atul@example.com','9876543210','Pune','2026-05-21'),
(2,'Ravi','Sharma',22,'Male','Mechanical','ravi@example.com','9876501234','Mumbai','2026-05-20'),
(3,'Sneha','Patil',23,'Female','Electronics','sneha@example.com','9876512345','Nagpur','2026-05-19')
ON DUPLICATE KEY UPDATE student_id = student_id;

SELECT *from students;
```
```
CREATE USER 'student'@'172.31.27.63' IDENTIFIED BY 'Password@123';
GRANT SELECT, INSERT, UPDATE, DELETE ON university.students TO 'student'@'172.31.27.63';
SHOW GRANTS FOR 'student'@'172.31.27.63';
SHOW DATABASES;
USE university;
SHOW TABLES;
SELECT * FROM students;
EXIT;
```
### Test MySQL connectivity

```bash
nc -zv 172.31.27.63 3306
mysql -h 172.31.27.63 -u student -p university
```

Enter Password@123. Run:

```sql
SELECT * FROM students;
EXIT;
```

Expected: TCP connection succeeds and three sample records appear on a fresh installation.

```
sudo nano db-config.example.php 
```
```
sudo nano /etc/university-db.php
```
```
<?php

return [
    'host'     => '172.31.27.63',
    'user'     => 'student',
    'password' => 'Password@123',
    'database' => 'university',
    'port'     => 3306
];
```
```
sudo systemctl restart apache2
sudo systemctl restart mysql
```
```
sudo mysql 
SHOW DATABASES;
USE university;
SHOW TABLES;
SELECT *from students;
```

## Test the webpage

Use the website opened in step 7. Click **Check DB connectivity** to run a live MySQL query against the students table. A successful check confirms connectivity and read access; a failed check shows an error without exposing credentials. If the database was disconnected when the page loaded, reload the page after fixing it to restore CRUD controls.

| CRUD | Action |
|---|---|
| Create | Add a student |
| Read | View students |
| Update | Edit a student |
| Delete | Delete a student |

Expected result: the initial table contains three sample students. Add one student, edit the city, then delete that student. The table should return to three records.

### Simple MySQL CRUD commands

Run each SQL command in order:

```sqlUSE university;

-- Create: Insert a new student
INSERT INTO students (
    first_name, last_name, age, gender, department,
    email, phone, city, admission_date
)
VALUES (
    'Demo', 'Student', 25, 'Male', 'Computer Science',
    'demo@example.com', '9876543219', 'Pune', '2026-12-17'
);

-- Store the newly inserted student ID
SET @id = LAST_INSERT_ID();

-- Read: Display all students
SELECT * FROM students;

-- Read: Display the newly inserted student
SELECT * FROM students WHERE student_id = @id;

-- Update: Modify student details
UPDATE students
SET city = 'Mumbai', age = 26, department = 'Information Technology'
WHERE student_id = @id;

-- Verify updated student details
SELECT * FROM students WHERE student_id = @id;

-- Delete: Remove the demo student
DELETE FROM students WHERE student_id = @id;

-- Verify remaining student records
SELECT * FROM students;

-- Exit MySQL
EXIT;
```

The test record is removed at the end. The variable @id stores its generated ID so existing students are not modified. The SQL table allows optional fields; the webpage requires all fields when adding a student.

### Troubleshooting

| Error | Check |
|---|---|
| Connection timed out | Security groups, UFW, network ACL and VPC routes |
| Connection refused | MySQL service and bind address |
| Access denied | Username, password and allowed client IP |
| Unknown database | Run database/setup.sql |
| Table does not exist | Confirm university.students exists |
| SSH timeout | Verify web public IP, My IP rule and db-sg SSH rule |
| apt update fails on DB | Check VPC DNS, private route table and NAT gateway status |
| HTTP 503 | Run `sudo tail -n 30 /var/log/apache2/error.log` and `sudo -u www-data php -l /etc/university-db.php` on web |
| Apache welcome page | Check that `web/index.php` was copied to `/var/www/html/index.php`, then open `/index.php` using the SSH tunnel |
| GitHub changes not visible | Run `git pull --ff-only` and copy `web/index.php` into Apache's document root again |
| Session expired | Reload the page and submit again |

For an existing lab, back up the database and configuration, skip the seed import, use the actual private IPs and create the student account with the grants in step 6. Run `git pull --ff-only` in the existing checkout instead of cloning. Use PHP 8.2+ with mysqli and mbstring. Keep credentials outside the web root and remove any obsolete credential files from it. Rotate previously exposed passwords and keep public HTTP closed.

## Clean up

1. Terminate lab instances and check for unused EBS volumes.
2. Delete `project-vpc` and its remaining lab networking resources using the VPC console.
3. Remove the lab key pair if unused.
