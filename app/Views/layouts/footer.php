        </div>

        <footer class="foot">
            Dữ liệu đồng bộ tự động từ <strong>HRMS</strong> lúc 06:00 hằng ngày
            (job <code>Sync_Employees_HRMS_to_HRM_AU2</code>).
        </footer>
    </main>
</div>

<script src="assets/layout.js"></script>
<script src="assets/select-search.js"></script>
<?php foreach (($scripts ?? []) as $script): ?>
<script src="assets/<?= e($script) ?>"></script>
<?php endforeach; ?>

</body>
</html>
