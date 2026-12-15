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
