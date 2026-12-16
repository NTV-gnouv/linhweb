# Healthy with Linh — CMS MVC cho XAMPP

Website PHP theo mô hình MVC tối giản, dùng MySQL/PDO và không cần Composer. Nội dung cũ trong các trang PHP tĩnh vẫn được giữ nguyên; khi cài mới, trình cài đặt nhập nội dung song ngữ của ba bài viết hiện có vào cơ sở dữ liệu.

## Yêu cầu

- PHP 8.1+ (khuyến nghị PHP 8.2+) với `pdo_mysql`, `fileinfo`, `mbstring`, `dom`.
- MySQL/MariaDB của XAMPP.
- Apache có bật `mod_rewrite`/`.htaccess` để áp dụng các giới hạn truy cập.

## Cài đặt XAMPP local

1. Đặt thư mục này tại `xampp/htdocs/linhweb`.
2. Khởi động **Apache** và **MySQL** trong XAMPP.
3. Mở `.env`, kiểm tra `APP_URL=http://localhost/linhweb`, tên database và tài khoản MySQL. Bản XAMPP mặc định thường dùng `root` không mật khẩu; hãy đổi nếu môi trường của bạn khác.
4. Mở `http://localhost/linhweb/install`, tạo username và mật khẩu quản trị dài tối thiểu 12 ký tự. Installer tự tạo database `linhweb_cms`, bảng và dữ liệu mẫu.
5. Quản trị tại `http://localhost/linhweb/login` (hoặc `http://localhost/linhweb/admin`).

Nếu thư mục dự án khác `linhweb`, cập nhật `APP_URL` trong `.env`. Không đưa `.env` lên Git; `.gitignore` đã loại trừ file này. Sau cài đặt, trang cài đặt sẽ bị khóa khi có tài khoản admin.

## Chức năng quản trị

- Bài viết song ngữ, trình soạn thảo nội dung, ảnh đại diện, danh mục, bản nháp/xuất bản, bài nổi bật và lịch xuất bản.
- Tạo/sửa/xóa danh mục và trang tĩnh; gắn trang/danh mục/liên kết tùy chỉnh vào menu.
- Thư viện ảnh theo `storage/uploads/YYYY/MM`, lưu tên ngẫu nhiên, chọn ảnh vào bài viết hoặc cài đặt giao diện.
- Tùy chỉnh thông tin trang, hero, ảnh, màu, font và mạng xã hội.
- Đăng ký bản tin lưu trong MySQL; danh sách subscriber có thể xóa từ quản trị.

## Thư mục

- `app/Controllers`, `app/Models`, `app/Views`: ứng dụng MVC.
- `database/schema.sql`: cấu trúc database; `install.php`: khởi tạo database và tài khoản admin.
- `storage/uploads`: file ảnh tải lên; thư mục chặn thực thi PHP.
- `assets`: CSS/JS frontend và CMS.
- `blog/`, `categories/`, các file HTML/PHP cũ: bản legacy giữ lại để đối chiếu; CMS dùng các URL chuẩn không đuôi `.php` (`/`, `/about`, `/blog/`, `/category/<slug>/`, `/post/<slug>/`, `/page/<slug>/`, `/login`, `/admin/...`).

## Bảo mật và vận hành

Đã áp dụng PDO prepared statements, mật khẩu `password_hash`, session cookie HttpOnly/SameSite, đổi session ID sau đăng nhập, CSRF, giới hạn đăng nhập theo IP, honeypot + giới hạn tốc độ newsletter, kiểm tra MIME/kích thước ảnh, tên file ngẫu nhiên, lọc HTML nội dung, escape output và chặn truy cập thư mục mã nguồn. Dữ liệu newsletter hiện được lưu nhưng chưa gửi email xác nhận/tích hợp dịch vụ email. Để chống spam production mạnh hơn, cấu hình thêm Cloudflare Turnstile/hCaptcha và xác nhận double opt-in; không bật `APP_DEBUG` trên máy chủ công khai.

XAMPP local không được thiết kế làm máy chủ production. Trước khi public, đổi mật khẩu DB mạnh, đặt `APP_DEBUG=false`, dùng HTTPS, backup database/ảnh định kỳ, giới hạn quyền ghi thư mục upload và cấu hình Apache DocumentRoot chỉ trỏ tới thư mục public (hiện root workspace được dùng làm web root để cài nhanh trên XAMPP).
