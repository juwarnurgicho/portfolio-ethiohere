<?php

$pageTitle = $pageTitle ?? APP_NAME;

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
        content="width=device-width, initial-scale=1.0">

    <meta name="description"
        content="EthioHire - Find jobs and career opportunities in Ethiopia and worldwide.">

    <meta name="theme-color" content="#ffffff">

    <title><?= e($pageTitle) ?> | EthioHire</title>

    <link rel="stylesheet"
        href="<?= e(url('assets/css/style.css')) ?>">

</head>

<body>

    <header class="main-header">

        <div class="container navbar">

            <!-- Website Logo -->
            <a href="<?= e(url()) ?>" class="logo">
                Ethio<span>Hire</span>
            </a>

            <!-- Navigation Links -->
            <nav class="nav-links">

                <a href="<?= e(url()) ?>">Home</a>

                <a href="<?= e(url('index.php#jobs')) ?>">
                    Find Jobs
                </a>

                <a href="<?= e(url('index.php#companies')) ?>">
                    Companies
                </a>

                <a href="<?= e(url('index.php#about')) ?>">
                    About Us
                </a>

            </nav>

            <!-- Authentication Buttons -->
            <div class="nav-actions">

                <a href="<?= e(url('login.php')) ?>"
                    class="login-link">
                    Login
                </a>

                <a href="<?= e(url('register.php')) ?>"
                    class="btn btn-primary">
                    Sign Up
                </a>

            </div>

        </div>

    </header>

    <main>