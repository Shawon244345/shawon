<?php include 'includes/header.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fraud Checker | Analytics Dashboard</title>
    
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    
    <!-- Animate.css for animations -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
    
    <style>
        :root {
            --primary-gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            --success-gradient: linear-gradient(135deg, #0ba360 0%, #3cba92 100%);
            --danger-gradient: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
            --warning-gradient: linear-gradient(135deg, #f6d365 0%, #fda085 100%);
            --card-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            --card-hover-shadow: 0 20px 40px -10px rgba(0, 0, 0, 0.15), 0 10px 10px -5px rgba(0, 0, 0, 0.06);
        }
        
        body {
            background: linear-gradient(135deg, #f5f7fa 0%, #e4edf5 100%);
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            min-height: 100vh;
        }
        
        .glass-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            border-radius: 20px;
            transition: all 0.3s ease;
        }
        
        .glass-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--card-hover-shadow);
        }
        
        .stat-card {
            border-radius: 16px;
            padding: 1.5rem;
            background: white;
            box-shadow: var(--card-shadow);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        
        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: var(--card-hover-shadow);
        }
        
        .stat-number {
            font-size: 2.2rem;
            font-weight: 800;
            background: var(--primary-gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        
        .courier-card {
            border-left: 4px solid;
            transition: all 0.3s ease;
        }
        
        .courier-card:hover {
            transform: translateX(5px);
        }
        
        .loading {
            display: none;
            width: 50px;
            height: 50px;
            border: 5px solid #f3f3f3;
            border-top: 5px solid #667eea;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        .fade-in {
            animation: fadeIn 0.5s ease-in;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .pulse {
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 rgba(102, 126, 234, 0.4); }
            70% { box-shadow: 0 0 0 10px rgba(102, 126, 234, 0); }
            100% { box-shadow: 0 0 0 0 rgba(102, 126, 234, 0); }
        }
        
        /* Responsive adjustments */
        @media (max-width: 768px) {
            .stat-number {
                font-size: 1.8rem;
            }
            
            .glass-card {
                margin: 0 10px;
            }
            
            .container {
                padding-left: 15px;
                padding-right: 15px;
            }
        }
        
        @media (max-width: 576px) {
            .stat-number {
                font-size: 1.5rem;
            }
            
            h2 {
                font-size: 1.5rem;
            }
            
            .btn {
                padding: 10px 20px;
                font-size: 1rem;
            }
        }
    </style>
</head>

<body>
    <div class="container py-4 py-lg-5 max-w-6xl">
        <!-- Header -->
        <div class="text-center mb-5">
            <h3 class="fw-bold display-6 mb-3 animate__animated animate__fadeInDown">
                <i class="fas fa-shield-alt text-primary me-3"></i>Fraud Detection System
            </h3>
            
        </div>

        <!-- Search Card -->
        <div class="glass-card shadow-lg p-4 p-md-5 mb-5 animate__animated animate__fadeIn">
            <div class="row align-items-center">
                <div class="col-lg-8 mb-3 mb-lg-0">
                    <div class="input-group input-group-lg">
                        <span class="input-group-text bg-primary text-white border-0">
                            <i class="fas fa-phone-alt"></i>
                        </span>
                        <input 
                            type="text" 
                            id="phone" 
                            class="form-control form-control-lg border-0 ps-3" 
                            placeholder="Enter customer phone number (e.g., 01XXXXXXXXX)"
                            onkeypress="if(event.key === 'Enter') checkFraud()"
                        >
                    </div>
                </div>
                <div class="col-lg-4 d-grid">
                    <button onclick="checkFraud()" class="btn btn-lg btn-primary rounded-pill pulse" id="checkBtn">
                        <i class="fas fa-search me-2"></i> Check Analysis
                    </button>
                </div>
            </div>
            <div class="text-center mt-4">
                <div class="loading mx-auto" id="loadingSpinner"></div>
            </div>
        </div>

        <!-- Overall Summary -->
        <div id="overallBox" class="hidden mb-5 fade-in">
            <h3 class="fw-bold mb-4">
                <i class="fas fa-chart-bar me-2 text-primary"></i> Overall Summary
            </h3>
            <div class="row g-4">
                <div class="col-md-4">
                    <div class="stat-card text-center">
                        <div class="stat-number" id="overallTotal">0</div>
                        <div class="label text-muted mt-2">
                            <i class="fas fa-box me-1"></i> Total Parcels
                        </div>
                        <div class="progress mt-3" style="height: 8px;">
                            <div class="progress-bar bg-primary" style="width: 100%"></div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="stat-card text-center">
                        <div class="stat-number text-success" id="overallDelivered">0</div>
                        <div class="label text-muted mt-2">
                            <i class="fas fa-check-circle me-1"></i> Delivered
                        </div>
                        <div class="progress mt-3" style="height: 8px;">
                            <div class="progress-bar bg-success" id="deliveredProgress" style="width: 0%"></div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="stat-card text-center">
                        <div class="stat-number text-danger" id="overallCancelled">0</div>
                        <div class="label text-muted mt-2">
                            <i class="fas fa-times-circle me-1"></i> Cancelled
                        </div>
                        <div class="progress mt-3" style="height: 8px;">
                            <div class="progress-bar bg-danger" id="cancelledProgress" style="width: 0%"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Courier Breakdown -->
        <div id="courierBox" class="hidden fade-in">
            <h3 class="fw-bold mb-4">
                <i class="fas fa-shipping-fast me-2 text-primary"></i> Courier Breakdown
            </h3>
            <div class="row g-4">
                <!-- Steadfast -->
                <div class="col-lg-4 col-md-6">
                    <div class="courier-card glass-card p-4 h-100" style="border-left-color: #667eea;">
                        <div class="d-flex align-items-center mb-3">
                            <div class="bg-primary bg-opacity-10 p-3 rounded-circle me-3">
                                <i class="fas fa-truck text-primary fs-4"></i>
                            </div>
                            <h5 class="fw-bold mb-0">Steadfast</h5>
                        </div>
                        <div class="row g-3">
                            <div class="col-6">
                                <div class="text-center p-2 bg-light rounded">
                                    <div class="fs-5 fw-bold text-primary" id="s_total">0</div>
                                    <small class="text-muted">Total</small>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="text-center p-2 bg-light rounded">
                                    <div class="fs-5 fw-bold text-success" id="s_delivered">0</div>
                                    <small class="text-muted">Delivered</small>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="text-center p-2 bg-light rounded">
                                    <div class="fs-5 fw-bold text-danger" id="s_cancelled">0</div>
                                    <small class="text-muted">Cancelled</small>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="text-center p-2 bg-light rounded">
                                    <div class="fs-5 fw-bold text-warning" id="s_successRate">0%</div>
                                    <small class="text-muted">Success Rate</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- RedX -->
                <div class="col-lg-4 col-md-6">
                    <div class="courier-card glass-card p-4 h-100" style="border-left-color: #f56565;">
                        <div class="d-flex align-items-center mb-3">
                            <div class="bg-danger bg-opacity-10 p-3 rounded-circle me-3">
                                <i class="fas fa-bolt text-danger fs-4"></i>
                            </div>
                            <h5 class="fw-bold mb-0">RedX</h5>
                        </div>
                        <div class="row g-3">
                            <div class="col-6">
                                <div class="text-center p-2 bg-light rounded">
                                    <div class="fs-5 fw-bold text-danger" id="r_total">0</div>
                                    <small class="text-muted">Total</small>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="text-center p-2 bg-light rounded">
                                    <div class="fs-5 fw-bold text-success" id="r_delivered">0</div>
                                    <small class="text-muted">Delivered</small>
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="text-center p-2 bg-light rounded">
                                    <div class="fs-5 fw-bold text-info" id="r_successRate">0%</div>
                                    <small class="text-muted">Delivery Success Rate</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Pathao -->
                <div class="col-lg-4 col-md-6">
                    <div class="courier-card glass-card p-4 h-100" style="border-left-color: #38b2ac;">
                        <div class="d-flex align-items-center mb-3">
                            <div class="bg-success bg-opacity-10 p-3 rounded-circle me-3">
                                <i class="fas fa-motorcycle text-success fs-4"></i>
                            </div>
                            <h5 class="fw-bold mb-0">Pathao</h5>
                        </div>
                        <div class="text-center py-4">
                            <div class="mb-3">
                                <i class="fas fa-info-circle fa-2x text-info mb-3"></i>
                            </div>
                            <div class="fs-4 fw-bold" id="p_status">N/A</div>
                            <small class="text-muted">Status Information</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Risk Assessment -->
        <div id="riskBox" class="hidden mt-5 fade-in">
            <div class="glass-card p-4 p-md-5">
                <h4 class="fw-bold mb-4">
                    <i class="fas fa-exclamation-triangle me-2 text-warning"></i> Risk Assessment
                </h4>
                <div class="alert" id="riskAlert">
                    <div class="d-flex align-items-center">
                        <div id="riskIcon" class="me-3 fs-2"></div>
                        <div>
                            <h5 class="fw-bold mb-1" id="riskTitle">Loading Risk Assessment...</h5>
                            <p class="mb-0" id="riskMessage">Analyzing parcel history data...</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Error Message -->
        <div class="text-center mt-4">
            <div class="alert alert-danger d-inline-flex align-items-center fade" id="error" role="alert">
                <i class="fas fa-exclamation-circle me-2"></i>
                <span id="errorText"></span>
            </div>
        </div>
    </div>

    <script>
        function checkFraud() {
            const phone = document.getElementById('phone').value.trim();
            if (!phone || phone.length < 11) {
                showError("Please enter a valid phone number (minimum 11 digits)");
                return;
            }

            // Reset UI
            document.getElementById("error").classList.remove("show");
            document.getElementById("overallBox").classList.add("hidden");
            document.getElementById("courierBox").classList.add("hidden");
            document.getElementById("riskBox").classList.add("hidden");
            
            // Show loading
            const checkBtn = document.getElementById("checkBtn");
            const spinner = document.getElementById("loadingSpinner");
            checkBtn.disabled = true;
            checkBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Checking...';
            spinner.style.display = "block";

            fetch(`https://egoluck.com/api/admin/customer/order/info?customer_phone=${phone}`)
            .then(res => {
                if (!res.ok) throw new Error('Network response was not ok');
                return res.json();
            })
            .then(data => {
                // Hide loading
                checkBtn.disabled = false;
                checkBtn.innerHTML = '<i class="fas fa-search me-2"></i> Check Analysis';
                spinner.style.display = "none";
                
                processData(data);
            })
            .catch(err => {
                console.error(err);
                checkBtn.disabled = false;
                checkBtn.innerHTML = '<i class="fas fa-search me-2"></i> Check Analysis';
                spinner.style.display = "none";
                showError("Failed to load data. Please check the phone number and try again.");
            });
        }

        function processData(data) {
            let total = 0, delivered = 0, cancelled = 0;
            let hasData = false;

            // Process Steadfast data
            if (data.steadfast_response) {
                const s = data.steadfast_response;
                const sTotal = Number(s.total_parcels || 0);
                const sDelivered = Number(s.total_delivered || 0);
                const sCancelled = Number(s.total_cancelled || 0);
                const sSuccessRate = sTotal > 0 ? Math.round((sDelivered / sTotal) * 100) : 0;
                
                document.getElementById("s_total").innerText = sTotal;
                document.getElementById("s_delivered").innerText = sDelivered;
                document.getElementById("s_cancelled").innerText = sCancelled;
                document.getElementById("s_successRate").innerText = `${sSuccessRate}%`;
                
                total += sTotal;
                delivered += sDelivered;
                cancelled += sCancelled;
                hasData = true;
            }

            // Process RedX data
            if (data.redx_response) {
                const r = data.redx_response;
                const rTotal = Number(r.totalParcels || 0);
                const rDelivered = Number(r.deliveredParcels || 0);
                const rSuccessRate = rTotal > 0 ? Math.round((rDelivered / rTotal) * 100) : 0;
                
                document.getElementById("r_total").innerText = rTotal;
                document.getElementById("r_delivered").innerText = rDelivered;
                document.getElementById("r_successRate").innerText = `${rSuccessRate}%`;
                
                total += rTotal;
                delivered += rDelivered;
                hasData = true;
            }

            // Process Pathao data
            if (data.pathao_response) {
                const pStatus = data.pathao_response.message || "No data available";
                document.getElementById("p_status").innerText = pStatus;
                hasData = true;
            }

            if (!hasData) {
                showError("No parcel data found for this phone number");
                return;
            }

            // Update overall stats
            document.getElementById("overallTotal").innerText = total;
            document.getElementById("overallDelivered").innerText = delivered;
            document.getElementById("overallCancelled").innerText = cancelled;
            
            // Update progress bars
            const deliveredProgress = total > 0 ? (delivered / total) * 100 : 0;
            const cancelledProgress = total > 0 ? (cancelled / total) * 100 : 0;
            
            document.getElementById("deliveredProgress").style.width = `${deliveredProgress}%`;
            document.getElementById("cancelledProgress").style.width = `${cancelledProgress}%`;

            // Show all sections with animation
            setTimeout(() => {
                document.getElementById("overallBox").classList.remove("hidden");
                setTimeout(() => {
                    document.getElementById("courierBox").classList.remove("hidden");
                    setTimeout(() => {
                        document.getElementById("riskBox").classList.remove("hidden");
                        assessRisk(total, delivered, cancelled);
                    }, 300);
                }, 300);
            }, 100);
        }

        function assessRisk(total, delivered, cancelled) {
            const riskBox = document.getElementById("riskBox");
            const riskIcon = document.getElementById("riskIcon");
            const riskTitle = document.getElementById("riskTitle");
            const riskMessage = document.getElementById("riskMessage");
            const alertDiv = document.getElementById("riskAlert");
            
            if (total === 0) {
                riskIcon.innerHTML = '<i class="fas fa-question-circle text-secondary"></i>';
                riskTitle.textContent = "No Data Available";
                riskMessage.textContent = "No parcel history found for analysis.";
                alertDiv.className = "alert alert-secondary";
                return;
            }
            
            const successRate = (delivered / total) * 100;
            const cancelRate = (cancelled / total) * 100;
            
            if (successRate >= 80) {
                riskIcon.innerHTML = '<i class="fas fa-check-circle text-success"></i>';
                riskTitle.textContent = "Low Risk";
                riskMessage.textContent = `Excellent delivery success rate (${Math.round(successRate)}%). This customer appears reliable.`;
                alertDiv.className = "alert alert-success";
            } else if (successRate >= 50) {
                riskIcon.innerHTML = '<i class="fas fa-exclamation-triangle text-warning"></i>';
                riskTitle.textContent = "Medium Risk";
                riskMessage.textContent = `Moderate delivery success rate (${Math.round(successRate)}%). Consider additional verification.`;
                alertDiv.className = "alert alert-warning";
            } else {
                riskIcon.innerHTML = '<i class="fas fa-times-circle text-danger"></i>';
                riskTitle.textContent = "High Risk";
                riskMessage.textContent = `Poor delivery success rate (${Math.round(successRate)}%). High cancellation rate (${Math.round(cancelRate)}%). Exercise caution.`;
                alertDiv.className = "alert alert-danger";
            }
        }

        function showError(message) {
            const errorDiv = document.getElementById("error");
            const errorText = document.getElementById("errorText");
            errorText.textContent = message;
            errorDiv.classList.add("show");
            
            // Auto hide after 5 seconds
            setTimeout(() => {
                errorDiv.classList.remove("show");
            }, 5000);
        }

        // Add input validation
        document.getElementById('phone').addEventListener('input', function(e) {
            this.value = this.value.replace(/[^\d]/g, '');
        });

        // Add fade in animation to page load
        document.addEventListener('DOMContentLoaded', function() {
            document.body.classList.add('animate__animated', 'animate__fadeIn');
        });
    </script>
    
    <!-- Bootstrap JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>