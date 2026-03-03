<?php
require_once '../config/init.php';
requireLogin();

// Handle AJAX request for variants
if (isset($_GET['get_variants'])) {
    $product_id = intval($_GET['product_id']);
    
    $query = "SELECT 
            pv.*,
            COALESCE((
                SELECT SUM(oi.quantity)
                FROM order_items oi
                JOIN orders o ON oi.order_id = o.id
                WHERE oi.variant_id = pv.id
                AND o.status NOT IN ('cancelled', 'return', 'partial_delivered')
            ),0) as ordered_quantity
        FROM product_variants pv
        WHERE pv.product_id = ?
        ORDER BY pv.size, pv.color";
        
    $stmt = $db->conn->prepare($query);
    $stmt->bind_param("i",$product_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $variants = [];
    while($row=$result->fetch_assoc()){
        $variants[]=$row;
    }
    header('Content-Type: application/json');
    echo json_encode(['variants'=>$variants]);
    exit();
}

// Handle stock update via AJAX
if (isset($_POST['update_stock'])) {
    $variant_id = intval($_POST['variant_id']);
    $new_stock = intval($_POST['stock']);

    $stmt = $db->conn->prepare("UPDATE product_variants SET stock=? WHERE id=?");
    $stmt->bind_param("ii",$new_stock,$variant_id);
    
    $success = $stmt->execute();
    
    header('Content-Type: application/json');
    echo json_encode(['success'=>$success,'new_stock'=>$new_stock]);
    exit();
}

$page_title="Stock Management";
$active_menu="stock";

// Fetch products with total stock
$query = "SELECT 
            p.id, p.name, p.sku, p.image_path, p.price, p.is_active,
            COALESCE(SUM(pv.stock),0) as total_stock
          FROM products p
          LEFT JOIN product_variants pv ON p.id=pv.product_id
          WHERE p.is_active=1
          GROUP BY p.id
          ORDER BY p.name";
$products_result = $db->conn->query($query);
?>

<?php include '../includes/header.php'; ?>

<div class="content-card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h2 class="card-title">Stock Management</h2>
        <button class="btn btn-outline-primary" onclick="exportToExcel()"><i class="fas fa-file-excel"></i> Export to Excel</button>
    </div>

    <div class="card-body">
        <!-- Filters -->
        <div class="row mb-3">
            <div class="col-12 col-md-4 mb-2"><input type="text" id="searchInput" class="form-control" placeholder="Search by product or SKU"></div>
            <div class="col-6 col-md-3 mb-2">
                <select id="statusFilter" class="form-select">
                    <option value="">All Status</option>
                    <option value="instock">In Stock</option>
                    <option value="lowstock">Low Stock</option>
                    <option value="outofstock">Out of Stock</option>
                </select>
            </div>
            <div class="col-6 col-md-3 mb-2">
                <select id="stockSort" class="form-select">
                    <option value="">Sort by Stock</option>
                    <option value="high">High to Low</option>
                    <option value="low">Low to High</option>
                </select>
            </div>
            <div class="col-12 col-md-2 mb-2">
                <button class="btn btn-secondary w-100" onclick="resetFilters()"><i class="fas fa-redo"></i> Reset</button>
            </div>
        </div>

        <!-- Products Table -->
        <div class="table-responsive">
            <table class="table table-hover" id="stockTable">
                <thead class="table-light">
                    <tr>
                        <th>Image</th>
                        <th>SKU</th>
                        <th>Price</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while($product=$products_result->fetch_assoc()): 
                        $total_stock=$product['total_stock'];
                        if($total_stock==0){ $status='Out of Stock'; $status_class='badge-danger'; $status_value='outofstock'; }
                        elseif($total_stock<=10){ $status='Low Stock'; $status_class='badge-warning'; $status_value='lowstock'; }
                        else{ $status='In Stock'; $status_class='badge-success'; $status_value='instock'; }
                    ?>
                    <tr class="product-row" data-id="<?php echo $product['id']; ?>" data-stock="<?php echo $total_stock; ?>" data-status="<?php echo $status_value; ?>">
                        <td>
                            <?php if(!empty($product['image_path'])): ?>
                                <img src="../<?php echo $product['image_path']; ?>" width="50" height="50" class="rounded object-fit-cover">
                            <?php else: ?>
                                <div class="bg-secondary rounded d-flex align-items-center justify-content-center" style="width:50px;height:50px;"><i class="fas fa-box text-white"></i></div>
                            <?php endif; ?>
                        </td>
                        <td><?php echo $product['sku'] ?: 'N/A'; ?></td>
                        <td>৳<?php echo number_format($product['price'],2); ?></td>
                        <td><span class="badge <?php echo $status_class; ?>"><?php echo $status; ?></span></td>
                        <td>
                            <button class="btn btn-sm btn-info view-variants" data-product-id="<?php echo $product['id']; ?>" data-bs-toggle="modal" data-bs-target="#variantsModal"><i class="fas fa-eye"></i> View</button>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Variants Modal -->
<div class="modal fade" id="variantsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Stock Details: <span id="modalProductName"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="table-responsive">
                    <table class="table table-bordered" id="variantsTable">
                        <thead>
                            <tr>
                                <th>Size</th>
                                <th>Color</th>
                                <th>Main Stock</th>
                                <th>Available</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody id="variantsTableBody"><tr><td colspan="6" class="text-center">Loading...</td></tr></tbody>
                    </table>
                </div>

                <div class="mt-3" id="updateStockForm" style="display:none;">
                    <h6>Update Main Stock</h6>
                    <form id="stockUpdateForm">
                        <input type="hidden" name="variant_id" id="updateVariantId">
                        <div class="row g-2 align-items-end">
                            <div class="col-6 col-md-3"><input type="text" id="updateSize" class="form-control" readonly placeholder="Size"></div>
                            <div class="col-6 col-md-3"><input type="text" id="updateColor" class="form-control" readonly placeholder="Color"></div>
                            <div class="col-6 col-md-4">
                                <div class="input-group">
                                    <button type="button" class="btn btn-outline-secondary" id="decreaseStock">-</button>
                                    <input type="number" name="stock" id="updateStockQty" class="form-control text-center" min="0" required>
                                    <button type="button" class="btn btn-outline-secondary" id="increaseStock">+</button>
                                </div>
                            </div>
                            <div class="col-6 col-md-2"><button type="submit" class="btn btn-primary w-100"><i class="fas fa-save"></i> Save</button></div>
                        </div>
                    </form>
                </div>

            </div>
        </div>
    </div>
</div>

<script>
// Filter & sort
document.getElementById('searchInput').addEventListener('input', filterTable);
document.getElementById('statusFilter').addEventListener('change', filterTable);
document.getElementById('stockSort').addEventListener('change', function(){
    const tbody=document.querySelector('#stockTable tbody');
    Array.from(tbody.querySelectorAll('.product-row')).sort((a,b)=>{
        const stockA=parseInt(a.dataset.stock);
        const stockB=parseInt(b.dataset.stock);
        return this.value==='high'?stockB-stockA:this.value==='low'?stockA-stockB:0;
    }).forEach(row=>tbody.appendChild(row));
});
function filterTable(){
    const s=document.getElementById('searchInput').value.toLowerCase();
    const f=document.getElementById('statusFilter').value;
    document.querySelectorAll('#stockTable tbody .product-row').forEach(row=>{
        const name=row.querySelector('td:nth-child(2)').textContent.toLowerCase();
        const sku=row.querySelector('td:nth-child(3)').textContent.toLowerCase();
        const status=row.dataset.status;
        row.style.display=((name.includes(s)||sku.includes(s)) && (!f||status===f))?'':'none';
    });
}
function resetFilters(){document.getElementById('searchInput').value='';document.getElementById('statusFilter').value='';document.getElementById('stockSort').value='';filterTable();}

// Variants modal
document.addEventListener('click', function(e){
    if(e.target.closest('.view-variants')){
        const btn=e.target.closest('.view-variants');
        const pid=btn.dataset.productId;
        const pname=btn.closest('tr').querySelector('td:nth-child(2)').innerText;
        document.getElementById('modalProductName').innerText=pname;
        document.getElementById('variantsTableBody').innerHTML='<tr><td colspan="6" class="text-center">Loading...</td></tr>';
        document.getElementById('updateStockForm').style.display='none';

        fetch(`stock.php?get_variants=1&product_id=${pid}`)
        .then(res=>res.json())
        .then(data=>{
            let html='';
            data.variants.forEach(v=>{
                const avail=parseInt(v.stock)-parseInt(v.ordered_quantity);
                let cls=avail<=0?'text-danger fw-bold':avail<=5?'text-warning fw-bold':'text-success fw-bold';
                html+=`<tr>
                    <td>${v.size||'N/A'}</td>
                    <td>${v.color||'N/A'}</td>
                    <td>${v.stock} Pair</td>
                    <td class="${cls}">${avail} Pair</td>
                    <td><button class="btn btn-sm btn-outline-primary edit-stock" data-id="${v.id}" data-size="${v.size}" data-color="${v.color}" data-stock="${v.stock}"><i class="fas fa-edit"></i> Edit</button></td>
                </tr>`;
            });
            document.getElementById('variantsTableBody').innerHTML = html;

            document.querySelectorAll('.edit-stock').forEach(b=>{
                b.addEventListener('click',function(){
                    document.getElementById('updateVariantId').value=this.dataset.id;
                    document.getElementById('updateSize').value=this.dataset.size;
                    document.getElementById('updateColor').value=this.dataset.color;
                    document.getElementById('updateStockQty').value=this.dataset.stock;
                    document.getElementById('updateStockForm').style.display='block';
                    document.getElementById('updateStockQty').focus();
                });
            });
        });
    }
});

// + / - buttons
document.addEventListener('click',function(e){
    const input=document.getElementById('updateStockQty'); if(!input) return;
    if(e.target.id==='increaseStock') input.value=parseInt(input.value||0)+1;
    if(e.target.id==='decreaseStock') input.value=Math.max(0,parseInt(input.value||0)-1);
});

// AJAX save stock
document.getElementById('stockUpdateForm').addEventListener('submit',function(e){
    e.preventDefault();
    const fd=new FormData(this); fd.append('update_stock',1);
    fetch('stock.php',{method:'POST',body:fd})
    .then(res=>res.json())
    .then(data=>{
        if(data.success){ alert('Main stock updated to '+data.new_stock); location.reload(); }
        else alert('Failed to update stock');
    });
});

// Export Excel
function exportToExcel(){
    const table=document.getElementById('stockTable');
    const blob=new Blob([`<html><head><meta charset="UTF-8"></head><body>${table.outerHTML}</body></html>`],{type:'application/vnd.ms-excel'});
    const url=URL.createObjectURL(blob); const a=document.createElement('a'); a.href=url; a.download=`stock_report_${new Date().toISOString().slice(0,10)}.xls`; document.body.appendChild(a); a.click(); document.body.removeChild(a); URL.revokeObjectURL(url);
}
</script>

<style>
.table th{background:#f1f5f9;border-bottom:2px solid #dee2e6;}
.table td{vertical-align:middle;}
.object-fit-cover{object-fit:cover;}
.badge-danger{background:#dc3545;}
.badge-warning{background:#ffc107;color:#000;}
.badge-success{background:#198754;}
#variantsTable th{background:#e9ecef;}
.modal-body{max-height:70vh;overflow-y:auto;}
@media(max-width:768px){.row.g-2 .col-6{margin-bottom:.5rem;}}
</style>

<?php include '../includes/footer.php'; ?>
