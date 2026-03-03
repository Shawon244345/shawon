function loadVariants(select, index) {
    const productId = select.value;
    const variantSelect = document.getElementById(`variants_${index}`);
    const priceInput = document.getElementById(`price_${index}`);
    
    if (!productId) {
        variantSelect.innerHTML = '<option value="">Default</option>';
        priceInput.value = '0.00';
        calculateTotal();
        return;
    }
    
    const selectedOption = select.options[select.selectedIndex];
    const basePrice = selectedOption.getAttribute('data-price');
    priceInput.value = parseFloat(basePrice).toFixed(2);
    
    // Store current value for fallback
    const currentValue = variantSelect.value;
    
    // Show loading
    variantSelect.innerHTML = '<option value="">Loading variants...</option>';
    variantSelect.disabled = true;
    
    // Fetch variants via AJAX
    fetch(`get_product_variants.php?product_id=${productId}`)
        .then(response => {
            if (!response.ok) {
                throw new Error('Network response was not ok');
            }
            return response.json();
        })
        .then(data => {
            variantSelect.innerHTML = '<option value="">Default</option>';
            variantSelect.disabled = false;
            
            if (data.success && data.variants && data.variants.length > 0) {
                data.variants.forEach(variant => {
                    const option = document.createElement('option');
                    option.value = variant.id;
                    
                    let variantText = '';
                    if (variant.size) variantText += `Size: ${variant.size}`;
                    if (variant.color) {
                        if (variantText) variantText += ', ';
                        variantText += `Color: ${variant.color}`;
                    }
                    if (variant.price) {
                        if (variantText) variantText += ' - ';
                        variantText += `৳${parseFloat(variant.price).toFixed(2)}`;
                    } else if (variant.base_price) {
                        if (variantText) variantText += ' - ';
                        variantText += `৳${parseFloat(variant.base_price).toFixed(2)}`;
                    }
                    
                    option.textContent = variantText || 'Variant';
                    option.setAttribute('data-price', variant.price || variant.base_price || basePrice);
                    variantSelect.appendChild(option);
                });
            }
            
            // Restore previous selection if possible
            if (currentValue) {
                variantSelect.value = currentValue;
            }
            
            calculateTotal();
        })
        .catch(error => {
            console.error('Error loading variants:', error);
            variantSelect.innerHTML = '<option value="">No variants available</option>';
            variantSelect.disabled = false;
            
            // Fallback: if there's a variant in the original order, try to keep it
            <?php if (!empty($order_items)): ?>
                <?php foreach ($order_items as $i => $item): ?>
                    if (<?php echo $i; ?> == index && <?php echo !empty($item['variant_id']) ? $item['variant_id'] : 'null'; ?> != null) {
                        // Try to add the specific variant option back
                        const option = document.createElement('option');
                        option.value = <?php echo !empty($item['variant_id']) ? $item['variant_id'] : '""'; ?>;
                        option.textContent = '<?php 
                            $text = "";
                            if (!empty($item['size'])) $text .= "Size: " . $item['size'];
                            if (!empty($item['color'])) {
                                if ($text) $text .= ", ";
                                $text .= "Color: " . $item['color'];
                            }
                            echo htmlspecialchars($text ?: "Selected Variant");
                        ?>';
                        option.selected = true;
                        variantSelect.appendChild(option);
                    }
                <?php endforeach; ?>
            <?php endif; ?>
            
            calculateTotal();
        });
}