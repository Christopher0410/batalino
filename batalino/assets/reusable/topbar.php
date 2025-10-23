<?php
// topbar.php - Reusable Top Bar Component
?>
<!-- Top Bar -->
<div class="top-bar">
    <h1><?php echo $page_title ?? 'Staff Dashboard'; ?></h1>
    <div class="user-profile">
        <div class="profile-avatar">
            <?php echo strtoupper(substr($current_user['name'], 0, 1)); ?>
        </div>
        <div class="profile-info">
            <h4><?php echo htmlspecialchars($current_user['name']); ?></h4>
            <p>Staff Member</p>
        </div>
    </div>
</div>