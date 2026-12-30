<?php if ($currentUser ?? null): ?>
        </main>
        <footer class="footer">
            &copy; <?= date('Y') ?> Taxi Service Management System
        </footer>
    </div>
</div>
<script>
function toggleSidebar(open) {
    document.getElementById('appSidebar')?.classList.toggle('open', open);
    document.getElementById('sidebarOverlay')?.classList.toggle('open', open);
}
</script>
<?php else: ?>
</main>
<footer class="footer">
    &copy; <?= date('Y') ?> Taxi Service Management System
</footer>
<?php endif; ?>
</body>
</html>
