<?php
require_once '../config/init.php';
requireLogin();
requireAdmin();

// =========================
// SKU Helpers
// =========================
function generateNextSKU($conn) {
    $res = $conn->query("SELECT sku FROM products WHERE sku REGEXP '^A[0-9]+$' ORDER BY CAST(SUBSTRING(sku,2) AS UNSIGNED) DESC LIMIT 1");
    if ($row = $res->fetch_assoc()) return 'A'.((int)substr($row['sku'],1)+1);
    return 'A1';
}

function skuExists($conn,$sku,$excludeId=0){
    $stmt=$conn->prepare("SELECT id FROM products WHERE sku=? AND id<>?");
    $stmt->bind_param("si",$sku,$excludeId);
    $stmt->execute();
    return $stmt->get_result()->num_rows>0;
}

// =========================
// AJAX SKU
// =========================
if(isset($_GET['get_next_sku'])){
    echo generateNextSKU($db->conn);
    exit;
}

// =========================
// DUPLICATE PRODUCT
// =========================
if(isset($_GET['duplicate_product'])){
    $id=(int)$_GET['duplicate_product'];
    $product=$db->conn->query("SELECT * FROM products WHERE id=$id")->fetch_assoc();
    if(!$product){$_SESSION['error']="Product not found.";header("Location: products.php");exit;}
    $newSku=generateNextSKU($db->conn);

    $stmt=$db->conn->prepare("INSERT INTO products (name,description,price,sku,image_path) VALUES (?,?,?,?,?)");
    $stmt->bind_param("ssdss",$product['name'],$product['description'],$product['price'],$newSku,$product['image_path']);
    $stmt->execute();
    $newId=$stmt->insert_id;

    $variants=$db->conn->query("SELECT * FROM product_variants WHERE product_id=$id");
    $stmtVar=$db->conn->prepare("INSERT INTO product_variants (product_id,size,color,stock) VALUES (?,?,?,?)");
    while($v=$variants->fetch_assoc()){
        $stmtVar->bind_param("issi",$newId,$v['size'],$v['color'],$v['stock']);
        $stmtVar->execute();
    }

    $_SESSION['success']="Product duplicated successfully!";
    header("Location: products.php");
    exit;
}

// =========================
// DELETE PRODUCT
// =========================
if(isset($_GET['delete_product'])){
    $id=(int)$_GET['delete_product'];
    $img=$db->conn->query("SELECT image_path FROM products WHERE id=$id")->fetch_assoc();
    if($img && $img['image_path'] && file_exists('../'.$img['image_path'])) unlink('../'.$img['image_path']);
    $db->conn->query("DELETE FROM product_variants WHERE product_id=$id");
    $db->conn->query("DELETE FROM products WHERE id=$id");
    $_SESSION['success']="Product deleted.";
    header("Location: products.php");
    exit;
}

// =========================
// ADD or EDIT PRODUCT
// =========================
if($_SERVER['REQUEST_METHOD']==='POST'){
    $name=trim($_POST['name']);
    $description=trim($_POST['description']);
    $price=(float)$_POST['price'];
    $sku=trim($_POST['sku']);

    $image_path=null;
    if(!empty($_FILES['image']['name'])){
        $ext=strtolower(pathinfo($_FILES['image']['name'],PATHINFO_EXTENSION));
        if(in_array($ext,['jpg','jpeg','png','gif'])){
            $image_path='uploads/products/'.uniqid().'.'.$ext;
            move_uploaded_file($_FILES['image']['tmp_name'],'../'.$image_path);
        }
    }

    // EDIT
    if(isset($_POST['edit_product'])){
        $id=(int)$_POST['product_id'];
        if($sku=='' || skuExists($db->conn,$sku,$id)) $sku=generateNextSKU($db->conn);

        if(!$image_path) $image_path=$_POST['existing_image'];

        $stmt=$db->conn->prepare("UPDATE products SET name=?,description=?,price=?,sku=?,image_path=? WHERE id=?");
        $stmt->bind_param("ssdssi",$name,$description,$price,$sku,$image_path,$id);
        $stmt->execute();

        // Delete old variants and add new ones
        $db->conn->query("DELETE FROM product_variants WHERE product_id=$id");
        if(!empty($_POST['variants'])){
            $stmtVar=$db->conn->prepare("INSERT INTO product_variants (product_id,size,color,stock) VALUES (?,?,?,?)");
            foreach($_POST['variants'] as $v){
                if($v['size'] && $v['color']){
                    $stock=(int)$v['stock'];
                    $stmtVar->bind_param("issi",$id,$v['size'],$v['color'],$stock);
                    $stmtVar->execute();
                }
            }
        }

        $_SESSION['success']="Product updated successfully!";
        header("Location: products.php");
        exit;
    }

    // ADD
    if(isset($_POST['add_product'])){
        if($sku=='' || skuExists($db->conn,$sku)) $sku=generateNextSKU($db->conn);
        $stmt=$db->conn->prepare("INSERT INTO products (name,description,price,sku,image_path) VALUES (?,?,?,?,?)");
        $stmt->bind_param("ssdss",$name,$description,$price,$sku,$image_path);
        $stmt->execute();
        $productId=$stmt->insert_id;

        if(!empty($_POST['variants'])){
            $stmtVar=$db->conn->prepare("INSERT INTO product_variants (product_id,size,color,stock) VALUES (?,?,?,?)");
            foreach($_POST['variants'] as $v){
                if($v['size'] && $v['color']){
                    $stock=(int)$v['stock'];
                    $stmtVar->bind_param("issi",$productId,$v['size'],$v['color'],$stock);
                    $stmtVar->execute();
                }
            }
        }

        $_SESSION['success']="Product & variants added successfully!";
        header("Location: products.php");
        exit;
    }
}

// =========================
// FETCH PRODUCTS
// =========================
$search=$_GET['search']??'';
$safe=$db->conn->real_escape_string($search);
$products=$db->conn->query("SELECT * FROM products WHERE name LIKE '%$safe%' OR sku LIKE '%$safe%' ORDER BY id DESC");
?>

<?php include '../includes/header.php'; ?>
<div class="container my-4">

<div class="d-flex justify-content-between mb-3">
    <h3>Product Management</h3>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addProductModal">+ Add Product</button>
</div>

<?php if(isset($_SESSION['success'])): ?>
    <div class="alert alert-success"><?=$_SESSION['success']; unset($_SESSION['success']);?></div>
<?php endif; ?>

<form class="mb-3">
    <input type="text" name="search" class="form-control" placeholder="Search by name or SKU" value="<?=htmlspecialchars($search)?>">
</form>

<div class="row">
<?php while($p=$products->fetch_assoc()): ?>
    <?php
        $variants=$db->conn->query("SELECT * FROM product_variants WHERE product_id={$p['id']}");
        $variantsArr=[];
        while($v=$variants->fetch_assoc()) $variantsArr[]=$v;
    ?>
    <div class="col-md-4 mb-3">
        <div class="card h-100 shadow-sm">
            <?php if($p['image_path']): ?>
                <img src="../<?=$p['image_path']?>" class="card-img-top" style="height:180px;object-fit:cover">
            <?php endif; ?>
            <div class="card-body">
                <h6><?=$p['name']?></h6>
                <small class="text-muted">SKU: <?=$p['sku']?></small>
                <div class="d-flex gap-2 mt-3 flex-wrap">
                    <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editProductModal<?=$p['id']?>">Edit</button>
                    <a href="?duplicate_product=<?=$p['id']?>" class="btn btn-sm btn-outline-secondary" onclick="return confirm('Duplicate product?')">Duplicate</a>
                    <a href="?delete_product=<?=$p['id']?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete product?')">Delete</a>
                </div>
            </div>
        </div>
    </div>

    <!-- EDIT PRODUCT MODAL -->
    <div class="modal fade" id="editProductModal<?=$p['id']?>">
        <div class="modal-dialog modal-lg">
            <form method="POST" enctype="multipart/form-data" class="modal-content">
                <div class="modal-header">
                    <h5>Edit Product</h5>
                    <button class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body row">
                    <input type="hidden" name="product_id" value="<?=$p['id']?>">
                    <input type="hidden" name="existing_image" value="<?=$p['image_path']?>">

                    <div class="col-md-6 mb-2"><label>Name</label>
                        <input name="name" class="form-control" value="<?=htmlspecialchars($p['name'])?>" required>
                    </div>
                    <div class="col-md-6 mb-2"><label>SKU</label>
                        <input name="sku" class="form-control" value="<?=htmlspecialchars($p['sku'])?>">
                        <small class="text-muted">Auto if empty</small>
                    </div>
                    <div class="col-md-6 mb-2"><label>Price</label>
                        <input name="price" type="number" step="0.01" class="form-control" value="<?=$p['price']?>" required>
                    </div>
                    <div class="col-md-6 mb-2"><label>Image</label>
                        <input type="file" name="image" class="form-control">
                    </div>
                    <div class="col-12 mb-2"><label>Description</label>
                        <textarea name="description" class="form-control"><?=htmlspecialchars($p['description'])?></textarea>
                    </div>

                    <!-- Variants -->
                    <hr>
                    <div class="col-12">
                        <h6 class="mb-2">Variants</h6>
                        <div class="row g-2 mb-2">
                            <div class="col-md-4"><input type="text" id="sizesInput<?=$p['id']?>" class="form-control" placeholder="Sizes (36,37,38)"></div>
                            <div class="col-md-4"><input type="text" id="colorsInput<?=$p['id']?>" class="form-control" placeholder="Colors (Black,White)"></div>
                            <div class="col-md-4"><button type="button" class="btn btn-outline-primary w-100" onclick="generateVariants(<?=$p['id']?>)">Generate Variants</button></div>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle">
                                <thead><tr><th>Size</th><th>Color</th><th>Stock</th><th></th></tr></thead>
                                <tbody id="variantTable<?=$p['id']?>"></tbody>
                            </table>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="addEmptyVariant(<?=$p['id']?>)">+ Add Manual Variant</button>
                    </div>

                </div>
                <div class="modal-footer">
                    <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button name="edit_product" class="btn btn-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    <script>
    let variantIndex<?=$p['id']?>=0;
    function generateVariants(pid=<?=$p['id']?>){
        const sizes=document.getElementById('sizesInput'+pid).value.split(',').map(s=>s.trim()).filter(Boolean);
        const colors=document.getElementById('colorsInput'+pid).value.split(',').map(c=>c.trim()).filter(Boolean);
        if(!sizes.length||!colors.length) return;
        sizes.forEach(size=>colors.forEach(color=>addVariantRow(pid,size,color,10)));
    }
    function addVariantRow(pid,size='',color='',stock=10){
        const table=document.getElementById('variantTable'+pid);
        const row=document.createElement('tr');
        row.innerHTML=`<td><input name="variants[${variantIndex<?=$p['id']?>}][size]" class="form-control form-control-sm" value="${size}" required></td>
                       <td><input name="variants[${variantIndex<?=$p['id']?>}][color]" class="form-control form-control-sm" value="${color}" required></td>
                       <td><input name="variants[${variantIndex<?=$p['id']?>}][stock]" type="number" class="form-control form-control-sm" value="${stock}" min="0"></td>
                       <td><button type="button" class="btn btn-sm btn-danger" onclick="this.closest('tr').remove()">×</button></td>`;
        table.appendChild(row);
        variantIndex<?=$p['id']?>++;
    }
    function addEmptyVariant(pid){ addVariantRow(pid); }

    // Preload existing variants
    const existingVariants<?=$p['id']?> = <?=json_encode($variantsArr)?>;
    existingVariants<?=$p['id']?>.forEach(v=>addVariantRow(<?=$p['id']?>,v.size,v.color,v.stock));
    </script>

<?php endwhile; ?>
</div>
</div>

<!-- ADD PRODUCT MODAL -->
<div class="modal fade" id="addProductModal">
    <div class="modal-dialog modal-lg">
        <form method="POST" enctype="multipart/form-data" class="modal-content">
            <div class="modal-header"><h5>Add Product</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body row">
                <div class="col-md-6 mb-2"><label>Name</label><input name="name" class="form-control" required></div>
                <div class="col-md-6 mb-2"><label>SKU</label><input name="sku" id="skuInput" class="form-control"><small class="text-muted">Auto if empty</small></div>
                <div class="col-md-6 mb-2"><label>Price</label><input name="price" type="number" step="0.01" class="form-control" required></div>
                <div class="col-md-6 mb-2"><label>Image</label><input type="file" name="image" class="form-control"></div>
                <div class="col-12 mb-2"><label>Description</label><textarea name="description" class="form-control"></textarea></div>

                <!-- Variants -->
                <hr>
                <div class="col-12">
                    <h6 class="mb-2">Variants</h6>
                    <div class="row g-2 mb-2">
                        <div class="col-md-4"><input type="text" id="sizesInput0" class="form-control" placeholder="Sizes (36,37,38)"></div>
                        <div class="col-md-4"><input type="text" id="colorsInput0" class="form-control" placeholder="Colors (Black,White)"></div>
                        <div class="col-md-4"><button type="button" class="btn btn-outline-primary w-100" onclick="generateVariants(0)">Generate Variants</button></div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle">
                            <thead><tr><th>Size</th><th>Color</th><th>Stock</th><th></th></tr></thead>
                            <tbody id="variantTable0"></tbody>
                        </table>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="addEmptyVariant(0)">+ Add Manual Variant</button>
                </div>
            </div>
            <div class="modal-footer"><button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button name="add_product" class="btn btn-primary">Save</button></div>
        </form>
    </div>
</div>

<script>
let variantIndex0=0;
function generateVariants(pid=0){
    const sizes=document.getElementById('sizesInput'+pid).value.split(',').map(s=>s.trim()).filter(Boolean);
    const colors=document.getElementById('colorsInput'+pid).value.split(',').map(c=>c.trim()).filter(Boolean);
    if(!sizes.length||!colors.length) return;
    sizes.forEach(size=>colors.forEach(color=>addVariantRow(pid,size,color,10)));
}
function addVariantRow(pid,size='',color='',stock=10){
    const table=document.getElementById('variantTable'+pid);
    const row=document.createElement('tr');
    row.innerHTML=`<td><input name="variants[${variantIndex0}][size]" class="form-control form-control-sm" value="${size}" required></td>
                   <td><input name="variants[${variantIndex0}][color]" class="form-control form-control-sm" value="${color}" required></td>
                   <td><input name="variants[${variantIndex0}][stock]" type="number" class="form-control form-control-sm" value="${stock}" min="0"></td>
                   <td><button type="button" class="btn btn-sm btn-danger" onclick="this.closest('tr').remove()">×</button></td>`;
    table.appendChild(row);
    variantIndex0++;
}
function addEmptyVariant(pid){ addVariantRow(pid); }

document.getElementById('addProductModal').addEventListener('shown.bs.modal',()=>{
    fetch('products.php?get_next_sku=1').then(r=>r.text()).then(sku=>{const i=document.getElementById('skuInput'); if(!i.value)i.value=sku;});
});
</script>

<?php include '../includes/footer.php'; ?>
