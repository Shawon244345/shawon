<?php
class Database {
    private $host = "localhost";
    private $username = "damalbdc_shoes_management";
    private $password = "shoes_management";
    private $database = "damalbdc_shoes_management";
    public $conn;

    public function __construct() {
        $this->conn = new mysqli($this->host, $this->username, $this->password);

        if ($this->conn->connect_error) {
            die("Connection failed: " . $this->conn->connect_error);
        }

        $this->createDatabase();
        $this->conn->select_db($this->database);
        $this->createTables();

        // ❌ NO DEMO DATA ANYMORE
        // $this->insertDemoData();  <-- removed
    }

    private function createDatabase() {
        $sql = "CREATE DATABASE IF NOT EXISTS $this->database";
        if ($this->conn->query($sql) === FALSE) {
            die("Error creating database: " . $this->conn->error);
        }
    }

    private function createTables() {

        $users_table = "CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            email VARCHAR(100) UNIQUE NOT NULL,
            password VARCHAR(255) NOT NULL,
            phone VARCHAR(20),
            address TEXT,
            role ENUM('admin','user') DEFAULT 'user',
            is_active BOOLEAN DEFAULT FALSE,
            salary DECIMAL(10,2) DEFAULT 0.00,
            commission_per_order DECIMAL(10,2) DEFAULT 0.00,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )";

        $products_table = "CREATE TABLE IF NOT EXISTS products (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(255) NOT NULL,
            description TEXT,
            price DECIMAL(10,2) NOT NULL,
            image VARCHAR(255),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )";

        $variants_table = "CREATE TABLE IF NOT EXISTS product_variants (
            id INT AUTO_INCREMENT PRIMARY KEY,
            product_id INT,
            size VARCHAR(10),
            color VARCHAR(50),
            stock INT DEFAULT 0,
            FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
        )";

        $shipping_table = "CREATE TABLE IF NOT EXISTS shipping_areas (
            id INT AUTO_INCREMENT PRIMARY KEY,
            area_name VARCHAR(100) NOT NULL,
            charge DECIMAL(10,2) NOT NULL,
            is_active BOOLEAN DEFAULT TRUE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )";

        $orders_table = "CREATE TABLE IF NOT EXISTS orders (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_number VARCHAR(20) UNIQUE NOT NULL,
            user_id INT,
            assigned_to INT,
            customer_name VARCHAR(100) NOT NULL,
            customer_phone VARCHAR(20) NOT NULL,
            customer_address TEXT NOT NULL,
            shipping_area_id INT,
            total_amount DECIMAL(10,2) NOT NULL,
            status ENUM('pending','confirmed','shipped','delivered','return','cancelled','hold','pre_order') DEFAULT 'pending',
            notes TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id),
            FOREIGN KEY (assigned_to) REFERENCES users(id),
            FOREIGN KEY (shipping_area_id) REFERENCES shipping_areas(id)
        )";

        $order_items_table = "CREATE TABLE IF NOT EXISTS order_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_id INT,
            product_id INT,
            variant_id INT,
            quantity INT NOT NULL,
            price DECIMAL(10,2) NOT NULL,
            FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
            FOREIGN KEY (product_id) REFERENCES products(id),
            FOREIGN KEY (variant_id) REFERENCES product_variants(id)
        )";

        $tables = [
            $users_table, 
            $products_table, 
            $variants_table, 
            $shipping_table, 
            $orders_table, 
            $order_items_table
        ];

        foreach ($tables as $table) {
            if ($this->conn->query($table) === FALSE) {
                die("Error creating table: " . $this->conn->error);
            }
        }
    }

    // ❌ Removed the full insertDemoData() function
}
?>
