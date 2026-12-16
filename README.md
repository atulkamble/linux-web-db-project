```
server | ubuntu | t3.medium | key.pem | SG: ssh, http, https, mysql
```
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
CREATE DATABASE IF NOT EXISTS university CHARACTER SET utf8mb4;
USE university;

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

INSERT INTO students
(student_id,first_name,last_name,age,gender,department,email,phone,city,admission_date)
VALUES
(1,'Atul','Kamble',24,'Male','Computer Science','atul@example.com','9876543210','Pune','2026-05-21'),
(2,'Ravi','Sharma',22,'Male','Mechanical','ravi@example.com','9876501234','Mumbai','2026-05-20'),
(3,'Sneha','Patil',23,'Female','Electronics','sneha@example.com','9876512345','Nagpur','2026-05-19')
ON DUPLICATE KEY UPDATE student_id = student_id;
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
```
nc -zv 172.31.27.63 3306
mysql -h 172.31.27.63 -u student -p university
```
```
Password@123
```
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













# AWS lab • Student directory on two EC2 instances

Deploy Apache and PHP in a **public subnet** and MySQL in a **separate private subnet**. Clone the application directly from [atulkamble/linux-web-db-project](https://github.com/atulkamble/linux-web-db-project), copy the PHP page into Apache's document root, then add, view, edit and delete student records in the browser.

## Architecture diagram

```mermaid
flowchart TD
    PC["Laptop · localhost:8080"] -->|"SSH tunnel · TCP 22"| NET["Internet"]
    subgraph VPC["project-vpc · 10.0.0.0/16"]
        IGW["Internet Gateway · student-igw"]
        subgraph PUB["Public subnet · 10.0.1.0/24"]
            PRT["public-rt · 0.0.0.0/0 → IGW"]
            WEB["Web EC2 · 10.0.1.10 · Apache + PHP · web-sg"]
            NAT["Public NAT Gateway · student-nat · Elastic IP"]
        end
        subgraph PRIV["Private subnet · 10.0.2.0/24"]
            DRT["private-rt · 0.0.0.0/0 → NAT"]
            DB["DB EC2 · 10.0.2.10 · MySQL · db-sg"]
            DATA[("university.students")]
        end
        WEB -->|"VPC local route · TCP 3306"| DB
        WEB -.->|"SSH · TCP 22"| DB
        DB --> DATA
        DB -->|"Outbound updates"| DRT
        DRT --> NAT
        NAT --> PRT
        WEB -->|"Outbound internet"| PRT
        PRT --> IGW
        IGW -->|"Inbound SSH"| WEB
    end
    NET <--> IGW
    classDef publicNode fill:#e0f2fe,stroke:#0284c7,color:#0c4a6e
    classDef privateNode fill:#dcfce7,stroke:#16a34a,color:#14532d
    classDef gateway fill:#fef3c7,stroke:#d97706,color:#78350f
    class WEB,PRT publicNode
    class DB,DATA,DRT privateNode
    class NAT,IGW gateway
```

The database has no public IP. MySQL and SSH access to it are allowed only from the web security group. Both route tables also have the automatic VPC local route (10.0.0.0/16). Route table nodes represent routing decisions, not separate network appliances.

Use one AWS Region throughout. The examples use Mumbai. EC2, storage, public IPv4 and NAT can incur charges. Follow step 9 when finished.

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

## Project files

```text
linux-web-db-project/
├── README.md
├── LICENSE
├── database/
│   └── setup.sql
└── web/
    ├── index.php
    └── db-config.example.php
```

## 1. Create the VPC and two subnets

### VPC and subnet CIDR chart

| Resource | IPv4 CIDR | Full address range | Purpose |
|---|---|---|---|
| project-vpc | `10.0.0.0/16` | 10.0.0.0 – 10.0.255.255 | Both subnets |
| public-subnet | `10.0.1.0/24` | 10.0.1.0 – 10.0.1.255 | Web server and NAT gateway |
| private-subnet | `10.0.2.0/24` | 10.0.2.0 – 10.0.2.255 | Database server |

1. Open **VPC → Your VPCs → Create VPC → VPC only**. Enter the VPC name and CIDR above. Keep default tenancy, select no IPv6 and create the VPC.
2. Select **project-vpc → Actions → Edit VPC settings**. Enable DNS resolution and DNS hostnames. Save.
3. Open **Subnets → Create subnet**. Select **project-vpc**. Enter the public subnet name and CIDR from the chart.
4. Click **Add new subnet**. Enter the private subnet name and CIDR. Choose the same Availability Zone for both, for example `ap-south-1a`. Click **Create subnet**.

## 2. Create gateways and route tables

### Internet Gateway and NAT Gateway chart

| Resource | Internet Gateway (IGW) | NAT Gateway |
|---|---|---|
| Name | student-igw | student-nat |
| VPC | project-vpc | project-vpc |
| Location | Attached to VPC | public-subnet (10.0.1.0/24) |
| Connectivity | Internet | Public |
| Elastic IP | Not required for IGW | Required for this zonal public NAT |
| Route table | public-rt | private-rt |
| Destination | 0.0.0.0/0 | 0.0.0.0/0 |
| Purpose | Internet access for public resources | Outbound internet access for private DB |

```mermaid
flowchart LR
    DB["DB server · private subnet"] -->|"private-rt: default route"| NAT["Public NAT gateway · public subnet"]
    NAT -->|"public-rt: default route"| IGW["Internet gateway"]
    WEB["Web server · public subnet"] -->|"public-rt: default route"| IGW
    IGW --> NET["Internet"]
    WEB -->|"VPC local route · TCP 3306"| DB
```

The NAT gateway allows outbound package downloads and return traffic; it does not allow unsolicited inbound internet connections to the database. MySQL traffic between the two EC2 instances uses the VPC local route, not either gateway.

### Route table examples

| Route table | Associate only with | Destination | Target |
|---|---|---|---|
| public-rt | public-subnet | `10.0.0.0/16` | local (automatic) |
| public-rt | public-subnet | `0.0.0.0/0` | Internet gateway • student-igw |
| private-rt | private-subnet | `10.0.0.0/16` | local (automatic) |
| private-rt | private-subnet | `0.0.0.0/0` | NAT gateway • student-nat |

1. **Internet gateways → Create internet gateway**. Name it `student-igw`. Choose **Actions → Attach to VPC → project-vpc** and attach.
2. **Route tables → Create route table**. Create `public-rt` in `project-vpc`. Select it and open **Routes → Edit routes → Add route**. Add the public default route from the chart and save.
3. Open **Subnet associations → Edit subnet associations**. Select only `public-subnet` and save.
4. **NAT gateways → Create NAT gateway**. Enter `student-nat`, choose **Zonal**, **public-subnet** and **Public** connectivity. Choose **Allocate Elastic IP**, create the gateway and wait for **Available**.
5. Repeat steps 2–3 for `private-rt`. Use `0.0.0.0/0 → NAT Gateway → student-nat` and associate only `private-subnet`.

**Check** each subnet under **VPC → Subnets → Route table**. Its two routes should match the chart.

## 3. Create security groups

Open **EC2 → Security Groups → Create security group**. Select `project-vpc`. Create `web-sg` first, then `db-sg`. Enter a short description for each and use **Add rule** for each inbound row.

| Security group | Inbound type | TCP port | Source |
|---|---|---|---|
| web-sg | SSH | 22 | My IP (/32) |
| db-sg | SSH | 22 | Custom → web-sg ID |
| db-sg | MySQL/Aurora | 3306 | Custom → web-sg ID |

Keep default outbound access (all traffic to `0.0.0.0/0`) on both groups. Keep the default network ACL. Never allow MySQL port 3306 from the entire internet. Leave inbound HTTP closed. The page has no login, so use the SSH tunnel in step 7.

## 4. Launch two EC2 instances

1. **EC2 → Key pairs → Create key pair**. Choose `student-lab`, RSA and PEM. Save `student-lab.pem` on your laptop.
2. **EC2 → Instances → Launch instances**. Use Ubuntu Server **24.04 LTS**, x86_64, `t3.micro`, the student-lab key and default storage for both servers.
3. Launch one instance per row. Under **Network settings → Edit**, choose `project-vpc`, the subnet, public IP setting and existing security group. Set the primary private IP under **Advanced network configuration**.

| Name | Subnet | Primary private IP | Auto-assign public IP | Security group |
|---|---|---|---|---|
| web | public-subnet | `10.0.1.10` | Enable | web-sg |
| db | private-subnet | `10.0.2.10` | Disable | db-sg |

**Check** both instances under **EC2 → Instances → Networking**. They must have the same VPC ID, different subnet IDs and the private IPs above. Only web should have a public IPv4 address. Wait for status checks to pass.

## 5. Connect to the database server

From your laptop, open a terminal in the folder containing student-lab.pem. Replace WEB_PUBLIC_IP with the actual web instance public IP.

```bash
chmod 400 student-lab.pem
ssh -i student-lab.pem -o "ProxyCommand=ssh -i student-lab.pem -W %h:%p ubuntu@WEB_PUBLIC_IP" ubuntu@10.0.2.10
```

## 6. Database server

Run the following commands **on the database EC2 instance after SSH login**.

### Install MySQL

```bash
sudo apt update
sudo apt install -y mysql-server git
sudo systemctl enable --now mysql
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

```bash
sudo nano /etc/mysql/mysql.conf.d/mysqld.cnf
```

Change the existing bind-address line to (leave mysqlx-bind-address unchanged):

```ini
bind-address = 10.0.2.10
```

```bash
sudo systemctl restart mysql
sudo systemctl status mysql --no-pager
sudo ss -lntp | grep 3306
```

Expected: MySQL listens on `10.0.2.10:3306`.

### Clone project source from GitHub on the database server

The database server downloads **only the SQL setup** from the same GitHub project:

```bash
git clone https://github.com/atulkamble/linux-web-db-project.git
cd linux-web-db-project
ls database/setup.sql
sudo mysql < database/setup.sql
sudo mysql
```

### Create the application user

Run in MySQL. Use Password@123 for this temporary classroom lab only. Choose a unique password for real deployments.

```sql
CREATE USER 'student'@'10.0.1.10' IDENTIFIED BY 'Password@123';
GRANT SELECT, INSERT, UPDATE, DELETE ON university.students TO 'student'@'10.0.1.10';
SHOW GRANTS FOR 'student'@'10.0.1.10';
SHOW DATABASES;
USE university;
SHOW TABLES;
SELECT * FROM students;
EXIT;
```

Run `exit` in the Linux shell to return to your laptop.

## 7. Web server

Connect from your laptop (replace WEB_PUBLIC_IP):

```bash
ssh -i student-lab.pem -L 8080:127.0.0.1:80 ubuntu@WEB_PUBLIC_IP
```

Keep this SSH session open. Run the following commands on the web server.

### Install Apache and PHP

```bash
sudo apt update
sudo apt install -y apache2 libapache2-mod-php php-mysql php-mbstring mysql-client netcat-openbsd git
sudo systemctl enable --now apache2
```

### Test MySQL connectivity

```bash
nc -zv 10.0.2.10 3306
mysql -h 10.0.2.10 -u student -p university
```

Enter Password@123. Run:

```sql
SELECT * FROM students;
EXIT;
```

Expected: TCP connection succeeds and three sample records appear on a fresh installation.

### Clone project source from GitHub on the web server

Run these commands **on the web EC2 instance**, not your laptop. Clone the exact project and confirm its PHP files:

```bash
cd ~
git clone https://github.com/atulkamble/linux-web-db-project.git
cd linux-web-db-project
ls -l web/
```

### Deploy GitHub PHP code to Apache

Apache serves files from `/var/www/html/`, **not** automatically from the Git clone. Copy `web/index.php` from the cloned repository and install the database configuration outside the public document root:

```bash
sudo cp web/index.php /var/www/html/index.php
sudo install -o root -g www-data -m 640 web/db-config.example.php /etc/university-db.php
sudo nano /etc/university-db.php
```

Use this exact PHP configuration (for the example IPs and temporary lab password):

```php
<?php
return [
    'host' => '10.0.2.10',
    'port' => 3306,
    'database' => 'university',
    'user' => 'student',
    'password' => 'Password@123',
];
```

The sample configuration already matches the classroom MySQL password. Change both settings if using a different password. Save with Ctrl+O, Enter, Ctrl+X. Escape apostrophes and backslashes in the PHP password string if needed.

```bash
sudo -u www-data php -l /etc/university-db.php
sudo php -l /var/www/html/index.php
sudo systemctl restart apache2
sudo systemctl status apache2 --no-pager
```

### Open the deployed GitHub webpage

Keep the SSH tunnel from the start of step 7 running. On **your laptop**, open:

**[http://localhost:8080/index.php](http://localhost:8080/index.php)**

You should see **Student Directory**, the **Check DB connectivity** button, the student CRUD form and table, and a visible **Source code** link to [github.com/atulkamble/linux-web-db-project](https://github.com/atulkamble/linux-web-db-project) in the footer.

The SSH tunnel is necessary because public HTTP port 80 is intentionally closed. This URL works only while connected to the web EC2 instance. To serve the app publicly, first add authentication and HTTPS; do not simply open HTTP for an unauthenticated CRUD page.

### Update the webpage after later GitHub changes

Run on the **web EC2 instance** whenever `web/index.php` changes in GitHub:

```bash
cd ~/linux-web-db-project
git pull --ff-only
sudo cp web/index.php /var/www/html/index.php
sudo php -l /var/www/html/index.php
sudo systemctl reload apache2
```

Refresh [http://localhost:8080/index.php](http://localhost:8080/index.php) in the laptop browser. `git pull` alone will not update the served Apache copy.

## 8. Test the webpage

Use the website opened in step 7. Click **Check DB connectivity** to run a live MySQL query against the students table. A successful check confirms connectivity and read access; a failed check shows an error without exposing credentials. If the database was disconnected when the page loaded, reload the page after fixing it to restore CRUD controls.

| CRUD | Action |
|---|---|
| Create | Add a student |
| Read | View students |
| Update | Edit a student |
| Delete | Delete a student |

Expected result: the initial table contains three sample students. Add one student, edit the city, then delete that student. The table should return to three records.

### Simple MySQL CRUD commands

Run on the web server:

```bash
mysql -h 10.0.2.10 -u student -p university
```

Run each SQL command in order:

```sql
-- Create
INSERT INTO students (first_name, last_name, city)
VALUES ('Demo', 'Student', 'Pune');

SET @id = LAST_INSERT_ID();

-- Read
SELECT * FROM students;

-- Update
UPDATE students SET city = 'Mumbai' WHERE student_id = @id;

SELECT * FROM students WHERE student_id = @id;

-- Delete
DELETE FROM students WHERE student_id = @id;

SELECT * FROM students;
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

## 9. Clean up

1. Terminate both lab instances and check for unused EBS volumes.
2. Delete `student-nat`. Wait for deletion, then release its Elastic IP.
3. Delete `project-vpc` and its remaining lab networking resources using the VPC console. Remove the lab key pair if unused.
