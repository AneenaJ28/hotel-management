<?php
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $conn = new mysqli("localhost", "root", "aneena@123", "hotel");

    if ($conn->connect_error) {
        die("<p style='color:red'>❌ Connection failed: " . $conn->connect_error . "</p>");
    }

    $firstName = $_POST["firstName"];
    $lastName = $_POST["lastName"];
    $phone = $_POST["phone"];
    $email = $_POST["email"];
    $address = $_POST["address"];

    $sql = "INSERT INTO guests (first_name, last_name, phone, email, address)
            VALUES (?, ?, ?, ?, ?)";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("sssss", $firstName, $lastName, $phone, $email, $address);

    if ($stmt->execute()) {
        echo "<p style='color:green'>✅ Guest added successfully!</p>";
    } else {
        echo "<p style='color:red'>❌ Error: " . $stmt->error . "</p>";
    }

    $stmt->close();
    $conn->close();
}
?>
