<?php $basePath = $basePath ?? ''; ?>
</main>
<footer class="site-footer">
    <div class="footer-inner">
        <h2>Healthy with Linh</h2>
        <p data-lang="en">Mindful living · Wellness · Personal stories</p>
        <p data-lang="vi">Sống tỉnh thức · Sức khỏe · Câu chuyện cá nhân</p>
        <div class="footer-socials" aria-label="Social media">
            <a href="https://www.youtube.com/@HealthywithLinh" target="_blank" rel="noopener" aria-label="YouTube" title="YouTube"><i class="fa-brands fa-youtube"></i></a>
            <a href="https://tiktok.com/@heathy.with.linh" target="_blank" rel="noopener" aria-label="TikTok" title="TikTok"><i class="fa-brands fa-tiktok"></i></a>
            <span aria-label="Instagram" title="Instagram"><i class="fa-brands fa-instagram"></i></span>
            <span aria-label="Facebook" title="Facebook"><i class="fa-brands fa-facebook-f"></i></span>
        </div>
        <div class="footer-links">
            <a href="mailto:Linhhoang.mindfulness@gmail.com">
                <span data-lang="en">Email:</span>
                <span data-lang="vi">Email:</span>
                Linhhoang.mindfulness@gmail.com
            </a>
            <a href="https://wa.me/31641546468" target="_blank" rel="noopener">
                <span data-lang="en">WhatsApp:</span>
                <span data-lang="vi">WhatsApp:</span>
                +31641546468
            </a>
        </div>
        <small>© <?= date('Y') ?> Healthy with Linh</small>
    </div>
</footer>
<?php include __DIR__ . '/newsletter-popup.php'; ?>
</body>
</html>
