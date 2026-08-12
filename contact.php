<?php
session_start();
require_once __DIR__ . '/db.php';

$errors = [];
$full_name = $_SESSION['user_name'] ?? '';
$email = $_SESSION['user_email'] ?? '';
$subject = '';
$message = '';

function onlyLettersAndSpaces(string $value): bool
{
    return (bool) preg_match('/^[A-Za-z\s]+$/', $value);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');

    if ($full_name === '') {
        $errors[] = 'Full name is required.';
    } elseif (!onlyLettersAndSpaces($full_name)) {
        $errors[] = 'Full name can only contain letters and spaces.';
    }

    if ($email === '') {
        $errors[] = 'Email address is required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }

    if ($subject === '') {
        $errors[] = 'Subject is required.';
    }

    if ($message === '') {
        $errors[] = 'Message is required.';
    }

    if (empty($errors)) {
        $stmt = $conn->prepare("
            INSERT INTO contacts (full_name, email, subject, message)
            VALUES (?, ?, ?, ?)
        ");

        if ($stmt) {
            $stmt->bind_param('ssss', $full_name, $email, $subject, $message);

            if ($stmt->execute()) {
                $_SESSION['contact_success_swal'] = 'Your message has been sent successfully.';
                header("Location: contact.php");
                exit();
            } else {
                $errors[] = 'Failed to send your message. Please try again.';
            }

            $stmt->close();
        } else {
            $errors[] = 'Something went wrong while preparing your message.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contact Us - Pure Check Sydney</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <style>
        :root {
            --primary: #198754;
            --primary-dark: #146c43;
            --primary-soft: #eaf7ef;
            --text-main: #1f2937;
            --text-soft: #6b7280;
            --bg-1: #f7fbf8;
            --bg-2: #eef8f1;
            --card-border: #e5efe8;
            --shadow: 0 14px 40px rgba(31, 41, 55, 0.08);
            --danger-bg: #fdecec;
            --danger-text: #b85353;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            color: var(--text-main);
            font-family: Arial, sans-serif;
            background:
                radial-gradient(circle at top right, rgba(25, 135, 84, 0.10), transparent 20%),
                linear-gradient(180deg, var(--bg-1) 0%, var(--bg-2) 100%);
        }

        .contact-hero {
            padding: 52px 0 24px;
        }

        .contact-hero h1 {
            font-size: 42px;
            font-weight: 800;
            color: var(--primary-dark);
            margin-bottom: 10px;
        }

        .contact-hero p {
            font-size: 17px;
            color: var(--text-soft);
            margin-bottom: 0;
            max-width: 760px;
        }

        .page-card {
            background: rgba(255,255,255,0.94);
            border: 1px solid var(--card-border);
            border-radius: 24px;
            box-shadow: var(--shadow);
            padding: 28px;
            height: 100%;
        }

        .contact-side-card {
            display: flex;
            flex-direction: column;
            gap: 18px;
            height: 100%;
        }

        .section-title {
            font-size: 28px;
            font-weight: 800;
            color: #173825;
            margin-bottom: 18px;
        }

        .form-label {
            font-weight: 700;
            color: #365043;
            margin-bottom: 8px;
        }

        .form-control {
            border-radius: 14px;
            padding: 13px 14px;
            border: 1px solid #d8e7dc;
            box-shadow: none;
        }

        .form-control:focus {
            border-color: #8ec5a3;
            box-shadow: 0 0 0 0.2rem rgba(25, 135, 84, 0.10);
        }

        textarea.form-control {
            min-height: 150px;
            resize: vertical;
        }

        .btn-send {
            border: none;
            border-radius: 14px;
            padding: 13px 22px;
            font-weight: 800;
            color: #fff;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            box-shadow: 0 12px 24px rgba(25, 135, 84, 0.18);
        }

        .btn-send:hover {
            background: linear-gradient(135deg, var(--primary-dark), #0f5c39);
            color: #fff;
        }

        .info-box {
            background: #f9fcfa;
            border: 1px solid #e7f1eb;
            border-radius: 18px;
            padding: 20px;
            width: 100%;
            min-width: 0;
        }

        .info-box h5 {
            font-weight: 800;
            color: #173825;
            margin-bottom: 16px;
            font-size: 22px;
        }

        .info-item {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            margin-bottom: 16px;
            color: #4c5f56;
            min-width: 0;
        }

        .info-item:last-child {
            margin-bottom: 0;
        }

        .info-item i {
            color: var(--primary);
            margin-top: 4px;
            width: 18px;
            flex-shrink: 0;
        }

        .info-item div {
            flex: 1;
            min-width: 0;
            overflow-wrap: anywhere;
            word-break: break-word;
            line-height: 1.7;
        }

        .faq-wrapper {
            margin-top: 36px;
        }

        .faq-item {
            background: rgba(255,255,255,0.94);
            border: 1px solid var(--card-border);
            border-radius: 18px;
            margin-bottom: 14px;
            overflow: hidden;
            box-shadow: 0 8px 24px rgba(31, 41, 55, 0.05);
        }

        .faq-question {
            width: 100%;
            border: none;
            background: #fff;
            padding: 18px 20px;
            text-align: left;
            font-size: 16px;
            font-weight: 800;
            color: #1e3a2a;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            cursor: pointer;
        }

        .faq-question span {
            flex: 1;
            min-width: 0;
        }

        .faq-question i {
            color: var(--primary);
            transition: transform 0.25s ease;
            flex-shrink: 0;
        }

        .faq-item.active .faq-question i {
            transform: rotate(180deg);
        }

        .faq-answer {
            display: none;
            padding: 0 20px 18px;
            color: #58697b;
            line-height: 1.8;
            font-size: 15px;
            background: #fcfffd;
        }

        .faq-item.active .faq-answer {
            display: block;
        }

        .alert-custom {
            border-radius: 16px;
        }

        .helper-note {
            color: var(--text-soft);
            font-size: 14px;
            margin-top: 10px;
        }

        @media (max-width: 991px) {
            .contact-side-card {
                height: auto;
            }
        }

        @media (max-width: 767px) {
            .contact-hero h1 {
                font-size: 34px;
            }

            .page-card {
                padding: 22px;
            }

            .section-title {
                font-size: 24px;
            }
        }
    </style>
</head>
<body>

<?php include "user_top_navbar.php"; ?>

<div class="container contact-hero">
    <h1>Contact Us</h1>
    <p>Have a question, suggestion, or need help? Send us a message and we’ll get back to you as soon as possible.</p>
</div>

<div class="container mb-5">
    <div class="row g-4 align-items-start">
        <div class="col-lg-7">
            <div class="page-card">
                <div class="section-title">Send a Message</div>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger alert-custom mb-4">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $error): ?>
                                <li><?php echo htmlspecialchars($error); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" action="" id="contactForm" novalidate>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="full_name" class="form-label">Full Name</label>
                            <input
                                type="text"
                                class="form-control"
                                id="full_name"
                                name="full_name"
                                value="<?php echo htmlspecialchars($full_name); ?>"
                                placeholder="Enter your full name"
                            >
                        </div>

                        <div class="col-md-6">
                            <label for="email" class="form-label">Email Address</label>
                            <input
                                type="email"
                                class="form-control"
                                id="email"
                                name="email"
                                value="<?php echo htmlspecialchars($email); ?>"
                                placeholder="Enter your email address"
                            >
                        </div>

                        <div class="col-12">
                            <label for="subject" class="form-label">Subject</label>
                            <input
                                type="text"
                                class="form-control"
                                id="subject"
                                name="subject"
                                value="<?php echo htmlspecialchars($subject); ?>"
                                placeholder="Enter message subject"
                            >
                        </div>

                        <div class="col-12">
                            <label for="message" class="form-label">Message</label>
                            <textarea
                                class="form-control"
                                id="message"
                                name="message"
                                placeholder="Write your message here"
                            ><?php echo htmlspecialchars($message); ?></textarea>
                        </div>

                        <div class="col-12">
                            <button type="submit" class="btn btn-send">
                                <i class="fa-solid fa-paper-plane me-2"></i>
                                Send Message
                            </button>
                        </div>

                        <div class="col-12">
                            <div class="helper-note">
                                Our team will review your message and reply as soon as possible.
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="page-card contact-side-card">
                <div class="section-title mb-1">Contact Information</div>

                <div class="info-box">
                    <h5>Reach Us</h5>

                    <div class="info-item">
                        <i class="fa-solid fa-location-dot"></i>
                        <div>Sydney, Australia</div>
                    </div>

                    <div class="info-item">
                        <i class="fa-solid fa-envelope"></i>
                        <div>support@purechecksydney.com</div>
                    </div>

                    <div class="info-item">
                        <i class="fa-solid fa-phone"></i>
                        <div>+61 4XX XXX XXX</div>
                    </div>
                </div>

                <div class="info-box">
                    <h5>Support Hours</h5>

                    <div class="info-item">
                        <i class="fa-regular fa-clock"></i>
                        <div>Monday - Friday: 9:00 AM to 6:00 PM</div>
                    </div>

                    <div class="info-item">
                        <i class="fa-regular fa-clock"></i>
                        <div>Saturday: 10:00 AM to 3:00 PM</div>
                    </div>

                    <div class="info-item">
                        <i class="fa-solid fa-circle-info"></i>
                        <div>We try to respond to all messages as quickly as possible.</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="faq-wrapper">
        <div class="section-title">Frequently Asked Questions</div>

        <div class="faq-item">
            <button type="button" class="faq-question">
                <span>How do I check whether an ingredient is halal or haram?</span>
                <i class="fa-solid fa-chevron-down"></i>
            </button>
            <div class="faq-answer">
                You can use the ingredient search feature by entering the ingredient name or E-code. The system will show whether it is halal, haram, or doubtful based on the available data.
            </div>
        </div>

        <div class="faq-item">
            <button type="button" class="faq-question">
                <span>What does “Doubtful” mean?</span>
                <i class="fa-solid fa-chevron-down"></i>
            </button>
            <div class="faq-answer">
                “Doubtful” means the source or processing of the ingredient is not fully confirmed. In such cases, extra verification from the manufacturer or halal certification is recommended.
            </div>
        </div>

        <div class="faq-item">
            <button type="button" class="faq-question">
                <span>Can I search by product name?</span>
                <i class="fa-solid fa-chevron-down"></i>
            </button>
            <div class="faq-answer">
                Yes. You can browse the products page to view products added by the admin and check their halal status, brand, category, and ingredient summary.
            </div>
        </div>

        <div class="faq-item">
            <button type="button" class="faq-question">
                <span>How accurate are AI-generated ingredient results?</span>
                <i class="fa-solid fa-chevron-down"></i>
            </button>
            <div class="faq-answer">
                AI-generated results are shown as guidance and should be treated carefully. For doubtful or unclear ingredients, manual verification and halal certification remain important.
            </div>
        </div>

        <div class="faq-item">
            <button type="button" class="faq-question">
                <span>Can I contact the admin if I cannot find an ingredient?</span>
                <i class="fa-solid fa-chevron-down"></i>
            </button>
            <div class="faq-answer">
                Yes. You can use the contact form on this page to send your question or request. The admin will be able to review your message from the admin panel later.
            </div>
        </div>
    </div>
</div>

<?php include "user_bottom_navbar.php"; ?>

<script>
const contactForm = document.getElementById('contactForm');

document.getElementById('full_name').addEventListener('input', function () {
    this.value = this.value.replace(/[^A-Za-z\s]/g, '');
});

if (contactForm) {
    contactForm.addEventListener('submit', function (e) {
        const fullName = document.getElementById('full_name').value.trim();
        const email = document.getElementById('email').value.trim();
        const subject = document.getElementById('subject').value.trim();
        const message = document.getElementById('message').value.trim();

        if (!fullName || !email || !subject || !message) {
            e.preventDefault();
            Swal.fire({
                icon: 'warning',
                title: 'Missing Fields',
                text: 'Please fill in all required fields.'
            });
            return;
        }

        if (!/^[A-Za-z\s]+$/.test(fullName)) {
            e.preventDefault();
            Swal.fire({
                icon: 'warning',
                title: 'Invalid Full Name',
                text: 'Full name can only contain letters and spaces.'
            });
            return;
        }

        if (!/^\S+@\S+\.\S+$/.test(email)) {
            e.preventDefault();
            Swal.fire({
                icon: 'warning',
                title: 'Invalid Email',
                text: 'Please enter a valid email address.'
            });
            return;
        }

        Swal.fire({
            title: 'Sending Message',
            text: 'Please wait while we send your message...',
            allowOutsideClick: false,
            allowEscapeKey: false,
            showConfirmButton: false,
            didOpen: () => {
                Swal.showLoading();
            }
        });
    });
}

document.querySelectorAll('.faq-question').forEach(function(button) {
    button.addEventListener('click', function() {
        const faqItem = this.parentElement;
        faqItem.classList.toggle('active');
    });
});

<?php if (isset($_SESSION['contact_success_swal'])): ?>
Swal.fire({
    icon: 'success',
    title: 'Message Sent',
    text: '<?php echo addslashes($_SESSION['contact_success_swal']); ?>',
    timer: 1700,
    showConfirmButton: false
});
<?php unset($_SESSION['contact_success_swal']); endif; ?>
</script>

</body>
</html>