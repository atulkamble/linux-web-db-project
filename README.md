# AWS EC2 lab • Student directory

Run Apache and PHP on a public Ubuntu EC2 instance and MySQL on a private one. Add, view, edit and delete sample students through an SSH tunnel. The page has no login. Keep public HTTP closed and use fictional data only.

| Instance | Subnet | Private IP | Public IPv4 |
|---|---|---|---|
| web | 10.0.1.0/24 | 10.0.1.10 | Enabled |
| db | 10.0.2.0/24 | 10.0.2.10 | Disabled |

Use one region throughout, for example Mumbai (ap-south-1). EC2, EBS, public IPv4 and NAT can incur charges. Delete lab resources when finished.

## 1. Create the network manually

```mermaid
flowchart TD
    PC[Laptop] -->|SSH 22| IGW[Internet gateway]
    IGW --> WEB
    subgraph VPC["student-vpc · 10.0.0.0/16"]
        subgraph PUB["public-subnet · 10.0.1.0/24"]
            WEB["web · web-sg · 10.0.1.10"]
            NAT[Public NAT gateway]
        end
        subgraph PRIV["private-subnet · 10.0.2.0/24"]
            DB["db · db-sg · 10.0.2.10"]
        end
        WEB -->|SSH 22 and MySQL 3306| DB
        DB -->|Package downloads| NAT
    end
    NAT --> IGW
    IGW --> NET[Internet]
```

### A. VPC and subnets

1. Open **VPC → Your VPCs → Create VPC**. Select **VPC only**. Enter `student-vpc`, IPv4 CIDR `10.0.0.0/16`, no IPv6 and default tenancy. Click **Create VPC**.
2. Select the VPC → **Actions → Edit VPC settings**. Enable DNS resolution and DNS hostnames. Save.
3. Go to **Subnets → Create subnet**. Select `student-vpc`. Enter the first row, click **Add new subnet**, enter the second row and click **Create subnet**. Choose the same available AZ for both.

| Subnet name | Example AZ | IPv4 CIDR | Instance | Route table to associate |
|---|---|---|---|---|
| public-subnet | ap-south-1a | 10.0.1.0/24 | web | public-rt |
| private-subnet | ap-south-1a | 10.0.2.0/24 | db | private-rt |

Leave subnet auto-assign public IPv4 disabled. Enable it only for web during launch.

### B. Internet gateway and public route table

1. **Internet gateways → Create internet gateway**. Name it `student-igw` and create it. Choose **Actions → Attach to VPC → student-vpc → Attach internet gateway**.
2. **Route tables → Create route table**. Name it `public-rt`, choose `student-vpc` and create.
3. Select `public-rt` → **Routes → Edit routes → Add route**. Enter `0.0.0.0/0`, target **Internet Gateway → student-igw**. Save changes.
4. **Subnet associations → Edit subnet associations**. Select only `public-subnet` and save.

### C. NAT gateway and private route table

1. **NAT gateways → Create NAT gateway**. Name it `student-nat`. Choose **Zonal** if prompted, subnet `public-subnet`, connectivity **Public**. Click **Allocate Elastic IP**, then **Create NAT gateway**. Wait for **Available**.
2. **Route tables → Create route table**. Name it `private-rt`, choose `student-vpc` and create.
3. Select `private-rt` → **Routes → Edit routes → Add route**. Enter `0.0.0.0/0`, target **NAT Gateway → student-nat**. Save changes.
4. **Subnet associations → Edit subnet associations**. Select only `private-subnet` and save.

### D. Verify routes

Open **Subnets**, select each subnet and check its **Route table** tab. AWS adds both local routes automatically. Leave the main route table unchanged.

| Route table | Associated subnet | Destination | Target | Purpose |
|---|---|---|---|---|
| public-rt | public-subnet | 10.0.0.0/16 | local | Web to database |
| public-rt | public-subnet | 0.0.0.0/0 | student-igw | Internet access |
| private-rt | private-subnet | 10.0.0.0/16 | local | Database to web |
| private-rt | private-subnet | 0.0.0.0/0 | student-nat | Outbound installs and updates |

## 2. Create two security groups

1. Open **EC2 → Security Groups → Create security group**. Name it `web-sg`, description `Laptop SSH access`, VPC `student-vpc`. Click **Add rule**, enter the web row below and choose **Create security group**. Copy its sg- ID.
2. Repeat for `db-sg`, description `SSH and MySQL from web`, same VPC. Click **Add rule** twice. For each source choose **Custom**, paste the web-sg ID and select the matching group. Save.
3. Keep the default outbound rule for both groups. Attach only the assigned group to each instance in step 3.

### Inbound rules

| Group | Type | Port | Source |
|---|---|---|---|
| web-sg | SSH | 22 | My IP (your public IPv4 /32) |
| db-sg | SSH | 22 | Custom → select web-sg by ID |
| db-sg | MySQL/Aurora | 3306 | Custom → select web-sg by ID |

### Outbound rules

| Group | Type | Ports | Destination |
|---|---|---|---|
| web-sg | All traffic | All | 0.0.0.0/0 |
| db-sg | All traffic | All | 0.0.0.0/0 |

Port 80 stays closed in the security group. The tunnel connects to Apache locally.

## 3. Launch both EC2 instances

1. **EC2 → Key pairs → Create key pair**. Choose `student-lab`, RSA, PEM. Save the file on your laptop.
2. **EC2 → Instances → Launch instances**. Enter `web`, select Ubuntu Server **24.04 LTS** (64-bit x86), `t3.micro`, and the student-lab key.
3. **Network settings → Edit**. Select the student VPC, public subnet, enable auto-assign public IP and select existing **web-sg**. Under **Advanced network configuration**, enter `10.0.1.10` for the primary private IP. Keep default storage and launch.
4. Repeat for `db` with the same image, type and key. Select the private subnet, disable public IP, select **db-sg** and enter `10.0.2.10` as primary private IP.
5. Wait for both status checks to pass. Copy the web instance's public IPv4 address.

## 4. Laptop • SSH to db through web

Run in macOS, Linux or WSL from the PEM directory. Replace WEB_PUBLIC_IP. Keep this terminal for the remaining steps. The key stays on your laptop.

```bash
chmod 400 student-lab.pem
WEB_IP=WEB_PUBLIC_IP
ssh -i student-lab.pem -o "ProxyCommand=ssh -i student-lab.pem -W %h:%p ubuntu@$WEB_IP" ubuntu@10.0.2.10
```

## 5. DB instance • after SSH

```bash
sudo apt update
sudo apt install -y mysql-server git
sudo systemctl enable --now mysql
sudo sed -i 's/^bind-address[[:space:]]*=.*/bind-address = 10.0.2.10/' /etc/mysql/mysql.conf.d/mysqld.cnf
sudo systemctl restart mysql
sudo ss -ltn 'sport = :3306'
git clone https://github.com/atulkamble/linux-web-db-project.git
cd linux-web-db-project
sudo mysql < database/setup.sql
sudo mysql
```

Expect `10.0.2.10:3306`. The [SQL file](database/setup.sql) creates the database, table and three example rows. Run the following at the **mysql>** prompt. Save the generated password immediately for step 6.

```sql
CREATE USER 'student_app'@'10.0.1.10' IDENTIFIED BY RANDOM PASSWORD;
GRANT SELECT, INSERT, UPDATE, DELETE ON university.student TO 'student_app'@'10.0.1.10';
SHOW GRANTS FOR 'student_app'@'10.0.1.10';
SELECT * FROM university.student;
EXIT;
```

Back at the db shell, return to the laptop.

```bash
exit
```

## 6. Laptop • SSH to web and start the tunnel

```bash
ssh -i student-lab.pem -L 127.0.0.1:8080:127.0.0.1:80 ubuntu@$WEB_IP
```

## 7. Web instance • after SSH

```bash
sudo apt update
sudo apt install -y apache2 libapache2-mod-php php-cli php-mysql php-mbstring mysql-client git
git clone https://github.com/atulkamble/linux-web-db-project.git
cd linux-web-db-project
mysql -h 10.0.2.10 -u student_app -p university -e 'SELECT COUNT(*) FROM student;'
```

Enter the generated password. Expect **3** on a fresh database. Install the config outside the website.

```bash
sudo install -o root -g www-data -m 0640 web/db-config.example.php /etc/university-db.php
sudo nano /etc/university-db.php
```

Replace only `REPLACE_WITH_YOUR_LAB_PASSWORD`. In the PHP string, write a backslash as `\\` and an apostrophe as `\'`. Save with Ctrl+O, Enter, Ctrl+X.

```bash
sudo php -l /etc/university-db.php
php -l web/index.php
sudo install -m 0644 web/index.php /var/www/html/index.php
sudo systemctl enable --now apache2
sudo systemctl restart apache2
curl -fsS http://127.0.0.1/index.php | grep 'Students ('
```

## 8. Test CRUD

Keep SSH open. On your laptop open [Student directory](http://127.0.0.1:8080/index.php).

1. **Create** a student with Asha, Rao, 21, Female, IT, asha@example.com, 9876500001, Pune, 2026-06-01. Click **Add student**.
2. **Read** the new row after refreshing. Expect four students.
3. **Update** using **Edit**. Change Pune to Mumbai and click **Save changes**.
4. **Delete** only the test row and confirm. Refresh and check that three students remain.

### Optional manual CRUD commands

On web, connect to MySQL. Run the SQL below in one session so the ID belongs to your test row.

```bash
mysql -h 10.0.2.10 -u student_app -p university
```

```sql
INSERT INTO student (first_name,last_name,age,gender,department,email,phone,city,admission_date)
VALUES ('Demo','Student',22,'Other','IT','demo@example.com','9876500002','Pune','2026-06-01');
SET @id = LAST_INSERT_ID();
SELECT * FROM student WHERE student_id = @id;
UPDATE student SET city = 'Mumbai' WHERE student_id = @id;
SELECT city FROM student WHERE student_id = @id;
DELETE FROM student WHERE student_id = @id;
SELECT COUNT(*) FROM student WHERE student_id = @id;
EXIT;
```

See [troubleshooting](troubleshoot.md) for connection errors and upgrades from the read-only version.

## 9. Clean up

Terminate both lab instances. Delete the lab NAT gateway, wait until deleted and release its Elastic IP. Delete the student VPC and check for leftover EBS volumes. Remove the lab key pair if no longer needed.
