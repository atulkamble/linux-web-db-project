# AWS lab • Student directory on two EC2 instances

Deploy Apache and PHP in a **public subnet** and MySQL in a **separate private subnet**. Use the web page to add, view, edit and delete sample students.

```mermaid
flowchart TD
    PC["Laptop · localhost:8080"] -->|SSH tunnel · 22| IGW[Internet gateway]
    subgraph VPC["student-vpc · 10.0.0.0/16"]
        subgraph Public["public-subnet · 10.0.1.0/24"]
            WEB["Web server · 10.0.1.10"]
            NAT[Public NAT gateway]
        end
        subgraph Private["private-subnet · 10.0.2.0/24"]
            DB["Database server · 10.0.2.10"]
        end
        WEB -->|MySQL 3306 and SSH 22| DB
        DB -->|Outbound downloads| NAT
    end
    IGW --> WEB
    NAT --> IGW
```

Use one AWS Region throughout. The examples use Mumbai. EC2, storage, public IPv4 and NAT can incur charges. Follow step 9 when finished.

## 1. Create the VPC and two subnets

### VPC and subnet CIDR chart

| Resource | IPv4 CIDR | Full address range | Purpose |
|---|---|---|---|
| student-vpc | `10.0.0.0/16` | 10.0.0.0 – 10.0.255.255 | Both subnets |
| public-subnet | `10.0.1.0/24` | 10.0.1.0 – 10.0.1.255 | Web server and NAT gateway |
| private-subnet | `10.0.2.0/24` | 10.0.2.0 – 10.0.2.255 | Database server |

1. Open **VPC → Your VPCs → Create VPC → VPC only**. Enter the VPC name and CIDR above. Keep default tenancy, select no IPv6 and create the VPC.
2. Select **student-vpc → Actions → Edit VPC settings**. Enable DNS resolution and DNS hostnames. Save.
3. Open **Subnets → Create subnet**. Select **student-vpc**. Enter the public subnet name and CIDR from the chart.
4. Click **Add new subnet**. Enter the private subnet name and CIDR. Choose the same Availability Zone for both, for example `ap-south-1a`. Click **Create subnet**.

## 2. Create gateways and route tables

### Route table examples

| Route table | Associate only with | Destination | Target |
|---|---|---|---|
| public-rt | public-subnet | `10.0.0.0/16` | local (automatic) |
| public-rt | public-subnet | `0.0.0.0/0` | Internet gateway • student-igw |
| private-rt | private-subnet | `10.0.0.0/16` | local (automatic) |
| private-rt | private-subnet | `0.0.0.0/0` | NAT gateway • student-nat |

The web server reaches MySQL through the local route. The database server uses NAT to download packages.

1. **Internet gateways → Create internet gateway**. Name it `student-igw`. Choose **Actions → Attach to VPC → student-vpc** and attach.
2. **Route tables → Create route table**. Create `public-rt` in `student-vpc`. Select it and open **Routes → Edit routes → Add route**. Add the public default route from the chart and save.
3. Open **Subnet associations → Edit subnet associations**. Select only `public-subnet` and save.
4. **NAT gateways → Create NAT gateway**. Enter `student-nat`, choose **Zonal**, **public-subnet** and **Public** connectivity. Choose **Allocate Elastic IP**, create the gateway and wait for **Available**.
5. Repeat steps 2–3 for `private-rt`. Use `0.0.0.0/0 → NAT Gateway → student-nat` and associate only `private-subnet`.

**Check** each subnet under **VPC → Subnets → Route table**. Its two routes should match the chart.

## 3. Create security groups

Open **EC2 → Security Groups → Create security group**. Select `student-vpc`. Create `web-sg` first, then `db-sg`. Enter a short description for each and use **Add rule** for each inbound row.

| Security group | Inbound type | TCP port | Source |
|---|---|---|---|
| web-sg | SSH | 22 | My IP (/32) |
| db-sg | SSH | 22 | Custom → web-sg ID |
| db-sg | MySQL/Aurora | 3306 | Custom → web-sg ID |

Keep default outbound access (all traffic to `0.0.0.0/0`) on both groups. Leave inbound HTTP closed. The page has no login, so use the SSH tunnel in step 7.

## 4. Launch two EC2 instances

1. **EC2 → Key pairs → Create key pair**. Choose `student-lab`, RSA and PEM. Save `student-lab.pem` on your laptop.
2. **EC2 → Instances → Launch instances**. Use Ubuntu Server **24.04 LTS**, x86_64, `t3.micro`, the student-lab key and default storage for both servers.
3. Launch one instance per row. Under **Network settings → Edit**, choose `student-vpc`, the subnet, public IP setting and existing security group. Set the primary private IP under **Advanced network configuration**.

| Name | Subnet | Primary private IP | Auto-assign public IP | Security group |
|---|---|---|---|---|
| web | public-subnet | `10.0.1.10` | Enable | web-sg |
| db | private-subnet | `10.0.2.10` | Disable | db-sg |

**Check** both instances under **EC2 → Instances → Networking**. They must have the same VPC ID, different subnet IDs and the private IPs above. Only web should have a public IPv4 address. Wait for status checks to pass.

## 5. Connect to the database server

**Laptop terminal** • Run from the PEM folder in macOS, Linux or WSL. Replace `WEB_PUBLIC_IP` with the web server’s public IPv4 address. This connects through web without copying the key.

```bash
chmod 400 student-lab.pem
WEB_IP=WEB_PUBLIC_IP
ssh -i student-lab.pem -o "ProxyCommand=ssh -i student-lab.pem -W %h:%p ubuntu@$WEB_IP" ubuntu@10.0.2.10
```

## 6. Install MySQL and create the database

**DB terminal** • Install MySQL, bind it to the private IP and load [three sample students](database/setup.sql).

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

**MySQL prompt** • Run the first line and save the generated password for step 7. Then run the remaining lines.

```sql
CREATE USER 'student_app'@'10.0.1.10' IDENTIFIED BY RANDOM PASSWORD;
GRANT SELECT, INSERT, UPDATE, DELETE ON university.student TO 'student_app'@'10.0.1.10';
SHOW GRANTS FOR 'student_app'@'10.0.1.10';
SELECT * FROM university.student;
EXIT;
```

**DB terminal** • Return to the same laptop terminal.

```bash
exit
```

## 7. Install Apache and PHP

**Laptop terminal** • Connect to web and keep this SSH session open.

```bash
ssh -i student-lab.pem -L 127.0.0.1:8080:127.0.0.1:80 ubuntu@$WEB_IP
```

**Web terminal** • Install the packages and test MySQL. Enter the password from step 6. Expect a count of **3**.

```bash
sudo apt update
sudo apt install -y apache2 libapache2-mod-php php-cli php-mysql php-mbstring mysql-client git
git clone https://github.com/atulkamble/linux-web-db-project.git
cd linux-web-db-project
mysql -h 10.0.2.10 -u student_app -p university -e 'SELECT COUNT(*) FROM student;'
```

**Web terminal** • Save the database settings outside the website folder.

```bash
sudo install -o root -g www-data -m 0640 web/db-config.example.php /etc/university-db.php
sudo nano /etc/university-db.php
```

Replace `REPLACE_WITH_YOUR_LAB_PASSWORD` with the generated password. Inside the PHP string, write a backslash as `\\` and an apostrophe as `\'`. Save with **Ctrl+O**, **Enter**, **Ctrl+X**.

**Web terminal** • Deploy the page. The final command should show **Students (3)**.

```bash
sudo php -l /etc/university-db.php
php -l web/index.php
sudo install -m 0644 web/index.php /var/www/html/index.php
sudo systemctl enable --now apache2
sudo systemctl restart apache2
curl -fsS http://127.0.0.1/index.php | grep 'Students ('
```

## 8. Test the student directory

On your laptop, open [http://127.0.0.1:8080/index.php](http://127.0.0.1:8080/index.php).

| Operation | Action | Expected result |
|---|---|---|
| Create | Fill all fields with sample data. Use Asha Rao and Pune. Click **Add student**. | 4 students |
| Read | Refresh the page. | Asha appears in the table |
| Update | Click **Edit**, change Pune to Mumbai and **Save changes**. | City shows Mumbai |
| Delete | Click **Delete** on Asha’s row and confirm. | 3 students |

<details>
<summary>Optional practice • Run CRUD manually in MySQL</summary>

**Web terminal**

```bash
mysql -h 10.0.2.10 -u student_app -p university
```

**MySQL prompt** • Run in one session. The final count should be zero for the deleted test ID.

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

</details>

For connection errors or an existing installation, see [Troubleshooting](troubleshoot.md).

## 9. Clean up

1. Terminate both lab instances and check for unused EBS volumes.
2. Delete `student-nat`. Wait for deletion, then release its Elastic IP.
3. Delete `student-vpc`. Remove the lab key pair if unused.
