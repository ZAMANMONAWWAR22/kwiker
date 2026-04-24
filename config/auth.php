<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function requireAdmin(): void {
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
        header('Location: /kwiker/login.php');
        exit;
    }
}

function requireSeeker(): void {
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'seeker') {
        header('Location: /kwiker/login.php');
        exit;
    }
}

// Alias kept for compatibility
function requireUser(): void { requireSeeker(); }

function requireTechnician(): void {
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'technician') {
        header('Location: /kwiker/login.php');
        exit;
    }
}

function isLoggedIn(): bool {
    return isset($_SESSION['auth_id']);
}

function currentRole(): string {
    return $_SESSION['role'] ?? '';
}

function currentName(): string {
    return $_SESSION['auth_name'] ?? 'Guest';
}
