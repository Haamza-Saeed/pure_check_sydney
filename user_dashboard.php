<?php
session_start();
$isLoggedIn = isset($_SESSION['user_id']);
$userName = $isLoggedIn ? ($_SESSION['user_name'] ?? 'User') : 'Guest';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Pure Check Sydney - Home</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<style>
body{
background:#f8f9fa;
font-family:Arial,sans-serif;
}

.hero-slider img{
height:500px;
object-fit:cover;
filter:brightness(60%);
}

.carousel-caption{
bottom:18%;
}

.carousel-caption h1,
.carousel-caption h2{
font-weight:700;
}

.section-block{
padding:70px 0;
}

.section-block h2{
font-weight:700;
margin-bottom:20px;
color:#198754;
}

.section-block p{
font-size:1.05rem;
line-height:1.8;
color:#444;
}

.section-img{
width:100%;
height:320px;
object-fit:cover;
border-radius:18px;
box-shadow:0 10px 30px rgba(0,0,0,0.12);
}

.ingredient-tags{
display:flex;
flex-wrap:wrap;
gap:12px;
margin-top:20px;
}

.ingredient-tags span{
background:#e9f7ef;
color:#198754;
padding:10px 16px;
border-radius:30px;
font-weight:600;
border:1px solid #cdebd8;
}

.feature-card{
border:none;
border-radius:18px;
box-shadow:0 8px 22px rgba(0,0,0,0.08);
transition:.3s ease;
height:100%;
}

.feature-card:hover{
transform:translateY(-5px);
}

.feature-icon{
width:70px;
height:70px;
background:#e9f7ef;
color:#198754;
display:flex;
align-items:center;
justify-content:center;
border-radius:50%;
font-size:28px;
margin-bottom:20px;
}

.final-check-box{
background:linear-gradient(135deg,#198754,#157347);
color:white;
border-radius:24px;
padding:50px 30px;
text-align:center;
box-shadow:0 12px 30px rgba(25,135,84,0.25);
}
</style>
</head>
<body>

<?php include "user_top_navbar.php"; ?>

<div id="homeSlider" class="carousel slide hero-slider" data-bs-ride="carousel">
    <div class="carousel-indicators">
        <button type="button" data-bs-target="#homeSlider" data-bs-slide-to="0" class="active"></button>
        <button type="button" data-bs-target="#homeSlider" data-bs-slide-to="1"></button>
        <button type="button" data-bs-target="#homeSlider" data-bs-slide-to="2"></button>
    </div>

    <div class="carousel-inner">
        <div class="carousel-item active">
            <img src="assets/images/slider1.jpg" class="d-block w-100">
            <div class="carousel-caption text-start">
                <h1>Check Food With Confidence</h1>
                <p>Discover whether products are Halal, Vegetarian, or doubtful before you buy.</p>
                <a href="#start-checking" class="btn btn-success btn-lg">Explore More</a>
            </div>
        </div>

        <div class="carousel-item">
            <img src="assets/images/slider2.jpg" class="d-block w-100">
            <div class="carousel-caption">
                <h2>Search Ingredients and E-Codes</h2>
                <p>Understand hidden additives and dietary concerns easily.</p>
            </div>
        </div>

        <div class="carousel-item">
            <img src="assets/images/slider3.jpg" class="d-block w-100">
            <div class="carousel-caption text-end">
                <h2>Trusted, Clear, and Simple</h2>
                <p>Built for users who want fast product verification.</p>
            </div>
        </div>
    </div>

    <button class="carousel-control-prev" type="button" data-bs-target="#homeSlider" data-bs-slide="prev">
        <span class="carousel-control-prev-icon"></span>
    </button>

    <button class="carousel-control-next" type="button" data-bs-target="#homeSlider" data-bs-slide="next">
        <span class="carousel-control-next-icon"></span>
    </button>
</div>

<div class="container" id="start-checking">
    <section class="section-block">
        <div class="row align-items-center g-5">
            <div class="col-lg-6">
                <h2>Introduction</h2>
                <p>Pure Check Sydney helps users understand whether grocery products match their dietary needs.</p>
                <p>Many supermarket products contain difficult ingredient names, E-codes, and unclear additives.</p>

                <button onclick="redirectPage('products.php')" class="btn btn-success me-2">View Products</button>
                <button onclick="redirectPage('contact.php')" class="btn btn-outline-success">Contact Us</button>
            </div>

            <div class="col-lg-6">
                <img src="assets/images/introduction.jpg" class="section-img">
            </div>
        </div>
    </section>

    <section class="section-block">
        <div class="row align-items-center g-5">
            <div class="col-lg-6">
                <img src="assets/images/ingredients.jpg" class="section-img">
            </div>

            <div class="col-lg-6">
                <h2>Most Searched Ingredients</h2>
                <p>These are commonly searched ingredients.</p>

                <div class="ingredient-tags">
                    <span>Gelatin</span>
                    <span>Rennet</span>
                    <span>Carmine</span>
                    <span>Alcohol</span>
                    <span>E471</span>
                    <span>E631</span>
                    <span>Mono & Diglycerides</span>
                    <span>Vanilla Extract</span>
                </div>

                <button onclick="redirectPage('products.php')" class="btn btn-success mt-4">Browse Products</button>
            </div>
        </div>
    </section>

    <section class="section-block">
        <div class="row align-items-center g-5">
            <div class="col-lg-6">
                <h2>What Can You Search?</h2>
                <p>You can check ingredients or E-codes.</p>

                <div class="row g-4 mt-2">
                    <div class="col-md-6">
                        <div class="card feature-card p-4">
                            <div class="feature-icon">
                                <i class="fa-solid fa-flask"></i>
                            </div>

                            <h5>Ingredient Check</h5>
                            <button onclick="handleCheckClick()" class="btn btn-outline-success">Check Ingredient</button>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="card feature-card p-4">
                            <div class="feature-icon">
                                <i class="fa-solid fa-barcode"></i>
                            </div>

                            <h5>E-Code Check</h5>
                            <button onclick="handleCheckClick()" class="btn btn-outline-success">Check E-Code</button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <img src="assets/images/search-options.jpg" class="section-img">
            </div>
        </div>
    </section>

    <section class="section-block pt-0 pb-5">
        <div class="final-check-box">
            <h2>Ready to Start?</h2>
            <p>Check ingredients and E-codes instantly.</p>
            <button class="btn btn-light btn-lg px-5" onclick="handleCheckClick()">Let's Check</button>
        </div>
    </section>
</div>

<?php include "user_bottom_navbar.php"; ?>

<script>
function redirectPage(url){
    Swal.fire({
        title:'Loading',
        text:'Redirecting...',
        icon:'success',
        timer:900,
        showConfirmButton:false
    });

    setTimeout(function(){
        window.location.href=url;
    },900);
}

function handleCheckClick(){
    const isLoggedIn = <?php echo $isLoggedIn ? 'true':'false'; ?>;

    if(!isLoggedIn){
        Swal.fire({
            icon:'warning',
            title:'Login Required',
            text:'Please login first to check ingredients.',
            confirmButtonText:'Login'
        }).then(()=>{
            window.location.href='login.php';
        });
        return;
    }

    Swal.fire({
        title:'Opening Search',
        text:'Loading ingredient search...',
        icon:'success',
        timer:900,
        showConfirmButton:false
    });

    setTimeout(function(){
        window.location.href='search_ingredient.php';
    },900);
}
</script>

</body>
</html>