<?php
$openapi = [
    "openapi" => "3.0.3",
    "info" => [
        "title" => "AK23 Studio Kits - High-Performance Core API & Full CUD Operational Layer",
        "description" => "Enterprise-grade, stateless REST API core for ak23studiokits.com with complete Create-Update-Delete (CUD) capabilities.\n\n### Architecture & Security Features:\n1. **Asymmetric RSA Handshake (`POST /api/v1/oauth/token`)**:\n   - Clients authenticate with 2048-bit RSA keypairs using SHA256 signatures over `<client_id>|<timestamp>`.\n2. **Stateless In-Memory JWT Verification (`Authorization: Bearer <token>`)**:\n   - All protected data transport routes validate tokens and scopes entirely in memory with zero database latency.\n3. **Full CUD Capabilities**:\n   - Production-grade mutations for Orders, Inventory/Products, Bundles, Discounts/Offers, Users, and Webhooks.\n   - ACID database transactions with row-level concurrency locking (`SELECT ... FOR UPDATE`).\n4. **Event-Driven Webhook Dispatcher**:\n   - Real-time cryptographic dispatch on state transitions (`order.created`, `order.paid`, `order.cancelled`, `inventory.updated`, `inventory.low_stock`, `review.submitted`).\n5. **Delegated User Identity Isolation**:\n   - User-scoped routes operate through `X-Authenticated-User-Email` or `X-Authenticated-User-Id`.\n6. **Multi-Tier Rate Limiting**:\n   - Machine callers: 5000 req/min; Public/Docs: 60 req/min.",
        "version" => "1.2.0",
        "contact" => [
            "name" => "AK23 Engineering Team",
            "url" => "https://ak23studiokits.com"
        ]
    ],
    "servers" => [
        [
            "url" => "http://localhost/ak23studikit/api/v1",
            "description" => "Local WAMP / Staging Environment"
        ],
        [
            "url" => "https://ak23studiokits.com/api/v1",
            "description" => "Production Server"
        ]
    ],
    "security" => [],
    "paths" => [
        // ==================== CORE & HEALTH ====================
        "/health" => [
            "get" => [
                "tags" => ["System"],
                "summary" => "Health Check & Operational Status",
                "responses" => [
                    "200" => ["description" => "API service is operational"]
                ]
            ]
        ],
        "/oauth/sample-signature" => [
            "get" => [
                "tags" => ["Authentication"],
                "summary" => "Generate Fresh Sample Handshake Headers (For UI Testing)",
                "description" => "Returns fresh server timestamp and pre-signed RSA-SHA256 signature for client `ak23_cc_gateway_prod`.",
                "responses" => [
                    "200" => ["description" => "Fresh sample headers generated"]
                ]
            ]
        ],
        "/oauth/token" => [
            "post" => [
                "tags" => ["Authentication"],
                "summary" => "Asymmetric OAuth 2.0 Token Exchange",
                "description" => "Authenticates a client using an RSA-SHA256 signature of `<client_id>|<timestamp>` and issues a short-lived 3600s JWT.",
                "parameters" => [
                    ["name" => "X-Client-ID", "in" => "header", "required" => true, "schema" => ["type" => "string", "example" => "ak23_cc_gateway_prod"]],
                    ["name" => "X-Timestamp", "in" => "header", "required" => true, "schema" => ["type" => "integer", "example" => time()]],
                    ["name" => "X-Signature", "in" => "header", "required" => true, "schema" => ["type" => "string", "example" => "base64_encoded_rsa_sha256_signature"]]
                ],
                "responses" => [
                    "200" => [
                        "description" => "Successful token exchange",
                        "content" => ["application/json" => ["schema" => ["\$ref" => "#/components/schemas/TokenResponse"]]]
                    ],
                    "401" => ["description" => "Invalid signature, expired timestamp, or unknown client", "content" => ["application/json" => ["schema" => ["\$ref" => "#/components/schemas/ErrorResponse"]]]]
                ]
            ]
        ],

        // ==================== DATA SYNC ====================
        "/sync/products" => [
            "get" => [
                "tags" => ["Data Sync"],
                "summary" => "Bulk Product Catalog Data Sync",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["name" => "page", "in" => "query", "schema" => ["type" => "integer", "default" => 1]],
                    ["name" => "limit", "in" => "query", "schema" => ["type" => "integer", "default" => 50]],
                    ["name" => "since", "in" => "query", "schema" => ["type" => "string", "format" => "date-time"]]
                ],
                "responses" => [
                    "200" => ["description" => "Product catalog records returned successfully"],
                    "401" => ["\$ref" => "#/components/responses/Unauthorized"],
                    "403" => ["\$ref" => "#/components/responses/Forbidden"]
                ]
            ]
        ],
        "/sync/orders" => [
            "get" => [
                "tags" => ["Data Sync"],
                "summary" => "Bulk Order & Transaction Sync",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["name" => "page", "in" => "query", "schema" => ["type" => "integer", "default" => 1]],
                    ["name" => "limit", "in" => "query", "schema" => ["type" => "integer", "default" => 50]],
                    ["name" => "since", "in" => "query", "schema" => ["type" => "string", "format" => "date-time"]]
                ],
                "responses" => [
                    "200" => ["description" => "Order transaction records returned successfully"],
                    "401" => ["\$ref" => "#/components/responses/Unauthorized"],
                    "403" => ["\$ref" => "#/components/responses/Forbidden"]
                ]
            ]
        ],
        "/sync/bundles" => [
            "get" => [
                "tags" => ["Data Sync"],
                "summary" => "Bulk Bundles & Composite Packages Sync",
                "security" => [["BearerAuth" => []]],
                "responses" => [
                    "200" => ["description" => "Bundle package definitions returned successfully"]
                ]
            ]
        ],

        // ==================== PRODUCTS & INVENTORY CUD ====================
        "/products" => [
            "post" => [
                "tags" => ["Products & Inventory"],
                "summary" => "Create New Product",
                "description" => "Creates a product entity with slug generation, currency conversions, and initial stock. Scope: `products:write`.",
                "security" => [["BearerAuth" => []]],
                "requestBody" => [
                    "required" => true,
                    "content" => [
                        "application/json" => [
                            "schema" => [
                                "type" => "object",
                                "required" => ["name", "price_usd"],
                                "properties" => [
                                    "name" => ["type" => "string", "example" => "AK23 Platinum Master Compressor"],
                                    "slug" => ["type" => "string", "example" => "ak23-platinum-master-compressor"],
                                    "description" => ["type" => "string", "example" => "Studio-grade dynamics processor plugin."],
                                    "price_usd" => ["type" => "number", "example" => 99.00],
                                    "price_tzs" => ["type" => "number", "example" => 247500.00],
                                    "stock_quantity" => ["type" => "integer", "example" => 150],
                                    "category_id" => ["type" => "string"],
                                    "download_url" => ["type" => "string", "example" => "https://downloads.ak23studiokits.com/plugins/compressor.zip"],
                                    "is_featured" => ["type" => "boolean", "example" => true]
                                ]
                            ]
                        ]
                    ]
                ],
                "responses" => [
                    "201" => ["description" => "Product created successfully"],
                    "422" => ["description" => "Validation error"]
                ]
            ]
        ],
        "/products/{id}" => [
            "put" => [
                "tags" => ["Products & Inventory"],
                "summary" => "Update Product Details",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["name" => "id", "in" => "path", "required" => true, "schema" => ["type" => "string"]]
                ],
                "requestBody" => [
                    "required" => true,
                    "content" => [
                        "application/json" => [
                            "schema" => [
                                "type" => "object",
                                "properties" => [
                                    "name" => ["type" => "string"],
                                    "price_usd" => ["type" => "number"],
                                    "price_tzs" => ["type" => "number"],
                                    "stock_quantity" => ["type" => "integer"],
                                    "description" => ["type" => "string"],
                                    "is_active" => ["type" => "integer", "enum" => [0, 1]]
                                ]
                            ]
                        ]
                    ]
                ],
                "responses" => [
                    "200" => ["description" => "Product updated successfully"],
                    "404" => ["description" => "Product not found"]
                ]
            ],
            "patch" => [
                "tags" => ["Products & Inventory"],
                "summary" => "Partially Update Product Details",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["name" => "id", "in" => "path", "required" => true, "schema" => ["type" => "string"]]
                ],
                "requestBody" => [
                    "required" => true,
                    "content" => ["application/json" => ["schema" => ["type" => "object"]]]
                ],
                "responses" => [
                    "200" => ["description" => "Product updated successfully"]
                ]
            ],
            "delete" => [
                "tags" => ["Products & Inventory"],
                "summary" => "Deactivate / Soft-Delete Product",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["name" => "id", "in" => "path", "required" => true, "schema" => ["type" => "string"]]
                ],
                "responses" => [
                    "200" => ["description" => "Product deactivated successfully"],
                    "404" => ["description" => "Product not found"]
                ]
            ]
        ],
        "/inventory/adjust" => [
            "post" => [
                "tags" => ["Products & Inventory"],
                "summary" => "Atomic Inventory Stock Adjustment",
                "description" => "Atomically adjusts product stock using database row locks (`SELECT ... FOR UPDATE`). Dispatches `inventory.updated` and `inventory.low_stock` webhooks.",
                "security" => [["BearerAuth" => []]],
                "requestBody" => [
                    "required" => true,
                    "content" => [
                        "application/json" => [
                            "schema" => [
                                "type" => "object",
                                "required" => ["product_id", "adjustment"],
                                "properties" => [
                                    "product_id" => ["type" => "string", "example" => "prod_sample_uuid"],
                                    "adjustment" => ["type" => "integer", "example" => -5, "description" => "Positive to increment, negative to decrement"],
                                    "reason" => ["type" => "string", "example" => "Warehouse physical count reconciliation"]
                                ]
                            ]
                        ]
                    ]
                ],
                "responses" => [
                    "200" => ["description" => "Stock adjusted successfully"],
                    "409" => ["description" => "Insufficient stock to complete decrement"],
                    "404" => ["description" => "Product not found"]
                ]
            ]
        ],

        // ==================== ORDERS & CHECKOUT ENGINE ====================
        "/orders" => [
            "post" => [
                "tags" => ["Orders & Checkout"],
                "summary" => "Create Order (Atomic Checkout Transaction)",
                "description" => "Executes full checkout transaction: validates items, locks stock (`FOR UPDATE`), checks coupon validity, calculates totals/tax, decrements inventory, and grants digital access in `user_library`.",
                "security" => [["BearerAuth" => []]],
                "requestBody" => [
                    "required" => true,
                    "content" => [
                        "application/json" => [
                            "schema" => [
                                "type" => "object",
                                "required" => ["customer_name", "billing_email", "currency", "items"],
                                "properties" => [
                                    "customer_name" => ["type" => "string", "example" => "Juma Hamisi"],
                                    "billing_email" => ["type" => "string", "format" => "email", "example" => "juma@example.com"],
                                    "phone_number" => ["type" => "string", "example" => "+255712345678"],
                                    "currency" => ["type" => "string", "enum" => ["USD", "TZS"], "example" => "USD"],
                                    "payment_method" => ["type" => "string", "example" => "selcom"],
                                    "discount_code" => ["type" => "string", "example" => "WELCOME10"],
                                    "items" => [
                                        "type" => "array",
                                        "items" => [
                                            "type" => "object",
                                            "required" => ["product_id", "quantity"],
                                            "properties" => [
                                                "product_id" => ["type" => "string", "example" => "prod_uuid_here"],
                                                "quantity" => ["type" => "integer", "example" => 1]
                                            ]
                                        ]
                                    ]
                                ]
                            ]
                        ]
                    ]
                ],
                "responses" => [
                    "201" => ["description" => "Order created and checkout transaction finalized"],
                    "409" => ["description" => "Insufficient stock or concurrency conflict"],
                    "422" => ["description" => "Validation error"]
                ]
            ]
        ],
        "/orders/checkout" => [
            "post" => [
                "tags" => ["Orders & Checkout"],
                "summary" => "Public Storefront Guest & Customer Checkout",
                "description" => "Executes full checkout transaction for storefront shoppers without requiring third-party API bearer token. Calculates totals, verifies coupons, reserves inventory stock, records order and items, and registers digital library entries.",
                "requestBody" => [
                    "required" => true,
                    "content" => [
                        "application/json" => [
                            "schema" => [
                                "type" => "object",
                                "required" => ["customer_name", "billing_email", "currency", "items"],
                                "properties" => [
                                    "customer_name" => ["type" => "string", "example" => "Storefront Customer"],
                                    "billing_email" => ["type" => "string", "format" => "email", "example" => "customer@ak23studiokits.com"],
                                    "phone_number" => ["type" => "string", "example" => "+255700000000"],
                                    "currency" => ["type" => "string", "enum" => ["USD", "TZS"], "example" => "USD"],
                                    "payment_method" => ["type" => "string", "example" => "selcom"],
                                    "discount_code" => ["type" => "string", "example" => "WELCOME10"],
                                    "items" => [
                                        "type" => "array",
                                        "items" => [
                                            "type" => "object",
                                            "required" => ["product_id", "quantity"],
                                            "properties" => [
                                                "product_id" => ["type" => "string", "example" => "prod_uuid_here"],
                                                "quantity" => ["type" => "integer", "example" => 1]
                                            ]
                                        ]
                                    ]
                                ]
                            ]
                        ]
                    ]
                ],
                "responses" => [
                    "201" => ["description" => "Checkout transaction finalized successfully"],
                    "409" => ["description" => "Insufficient stock or concurrency conflict"],
                    "422" => ["description" => "Validation error"]
                ]
            ]
        ],
        "/orders/{id}/invoice" => [
            "get" => [
                "tags" => ["Orders & Checkout"],
                "summary" => "Order Invoice & POS Receipt (HTML/PDF)",
                "description" => "Generates and renders a professional invoice or receipt for the specified order. Supports branded A4 format (format=branded) or 80mm POS thermal receipt format (format=thermal), with options for in-browser printing or downloadable PDF.",
                "parameters" => [
                    ["name" => "id", "in" => "path", "required" => true, "schema" => ["type" => "string"], "description" => "Order ID or order number"],
                    ["name" => "format", "in" => "query", "required" => false, "schema" => ["type" => "string", "enum" => ["branded", "thermal"], "default" => "branded"], "description" => "Receipt styling format: branded (A4 with logo & badges) or thermal (80mm POS strip)"],
                    ["name" => "pdf", "in" => "query", "required" => false, "schema" => ["type" => "string", "enum" => ["0", "1"], "default" => "0"], "description" => "Set to 1 to trigger PDF download / print intent"],
                    ["name" => "download", "in" => "query", "required" => false, "schema" => ["type" => "string", "enum" => ["0", "1"], "default" => "0"], "description" => "Set to 1 to force browser download"]
                ],
                "responses" => [
                    "200" => [
                        "description" => "Rendered printable invoice HTML or downloadable file",
                        "content" => [
                            "text/html" => [
                                "schema" => ["type" => "string"]
                            ]
                        ]
                    ],
                    "404" => ["description" => "Order not found"]
                ]
            ]
        ],
        "/orders/{id}/status" => [
            "patch" => [
                "tags" => ["Orders & Checkout"],
                "summary" => "Update Order Status Transition",
                "description" => "Transitions order status (`pending` -> `paid` -> `completed` / `cancelled`). Provisions digital library on completion, or rolls back inventory if cancelled. Scope: `orders:write`.",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["name" => "id", "in" => "path", "required" => true, "schema" => ["type" => "string"]]
                ],
                "requestBody" => [
                    "required" => true,
                    "content" => [
                        "application/json" => [
                            "schema" => [
                                "type" => "object",
                                "required" => ["status"],
                                "properties" => [
                                    "status" => ["type" => "string", "enum" => ["pending", "paid", "shipped", "completed", "cancelled"], "example" => "paid"],
                                    "payment_reference" => ["type" => "string", "example" => "SELCOM_REF_98124"]
                                ]
                            ]
                        ]
                    ]
                ],
                "responses" => [
                    "200" => ["description" => "Order status updated"],
                    "404" => ["description" => "Order not found"]
                ]
            ]
        ],
        "/orders/{id}" => [
            "delete" => [
                "tags" => ["Orders & Checkout"],
                "summary" => "Cancel Order & Revert Inventory",
                "description" => "Cancels the order and atomically restores product line item quantities to inventory.",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["name" => "id", "in" => "path", "required" => true, "schema" => ["type" => "string"]]
                ],
                "responses" => [
                    "200" => ["description" => "Order cancelled and stock restored"],
                    "404" => ["description" => "Order not found"]
                ]
            ]
        ],

        // ==================== BUNDLES CUD ====================
        "/bundles" => [
            "post" => [
                "tags" => ["Bundles"],
                "summary" => "Create Bundle Package",
                "description" => "Creates bundle package and inserts item linkages into `bundle_products`. Scope: `bundles:write`.",
                "security" => [["BearerAuth" => []]],
                "requestBody" => [
                    "required" => true,
                    "content" => [
                        "application/json" => [
                            "schema" => [
                                "type" => "object",
                                "required" => ["title", "bundle_price", "product_ids"],
                                "properties" => [
                                    "title" => ["type" => "string", "example" => "Vocal Producer Ultimate Suite"],
                                    "description" => ["type" => "string", "example" => "All essential vocal tuning, compression, and reverb tools."],
                                    "bundle_price" => ["type" => "number", "example" => 149.00],
                                    "product_ids" => [
                                        "type" => "array",
                                        "items" => ["type" => "string"],
                                        "example" => ["prod_uuid_1", "prod_uuid_2"]
                                    ]
                                ]
                            ]
                        ]
                    ]
                ],
                "responses" => [
                    "201" => ["description" => "Bundle package created successfully"]
                ]
            ]
        ],
        "/bundles/{id}" => [
            "put" => [
                "tags" => ["Bundles"],
                "summary" => "Update Bundle Package & Synchronize Products",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["name" => "id", "in" => "path", "required" => true, "schema" => ["type" => "string"]]
                ],
                "requestBody" => [
                    "required" => true,
                    "content" => ["application/json" => ["schema" => ["type" => "object"]]]
                ],
                "responses" => [
                    "200" => ["description" => "Bundle updated successfully"]
                ]
            ],
            "patch" => [
                "tags" => ["Bundles"],
                "summary" => "Partially Update Bundle Package",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["name" => "id", "in" => "path", "required" => true, "schema" => ["type" => "string"]]
                ],
                "requestBody" => [
                    "required" => true,
                    "content" => ["application/json" => ["schema" => ["type" => "object"]]]
                ],
                "responses" => [
                    "200" => ["description" => "Bundle updated successfully"]
                ]
            ],
            "delete" => [
                "tags" => ["Bundles"],
                "summary" => "Delete Bundle Package",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["name" => "id", "in" => "path", "required" => true, "schema" => ["type" => "string"]]
                ],
                "responses" => [
                    "200" => ["description" => "Bundle deleted successfully"]
                ]
            ]
        ],

        // ==================== DISCOUNTS & OFFERS CUD ====================
        "/discounts" => [
            "post" => [
                "tags" => ["Marketing & Discounts"],
                "summary" => "Create Promotional Discount / Coupon Code",
                "security" => [["BearerAuth" => []]],
                "requestBody" => [
                    "required" => true,
                    "content" => [
                        "application/json" => [
                            "schema" => [
                                "type" => "object",
                                "required" => ["code", "discount_value", "valid_until"],
                                "properties" => [
                                    "code" => ["type" => "string", "example" => "SPRING30"],
                                    "discount_type" => ["type" => "string", "enum" => ["percentage", "fixed_amount"], "example" => "percentage"],
                                    "discount_value" => ["type" => "number", "example" => 30.00],
                                    "min_purchase_usd" => ["type" => "number", "example" => 50.00],
                                    "usage_limit" => ["type" => "integer", "example" => 200],
                                    "valid_until" => ["type" => "string", "format" => "date-time", "example" => "2027-01-01 00:00:00"]
                                ]
                            ]
                        ]
                    ]
                ],
                "responses" => [
                    "201" => ["description" => "Discount promo code created successfully"],
                    "409" => ["description" => "Discount code already exists"]
                ]
            ]
        ],
        "/discounts/{id}" => [
            "patch" => [
                "tags" => ["Marketing & Discounts"],
                "summary" => "Update Discount Code Details / Active State",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["name" => "id", "in" => "path", "required" => true, "schema" => ["type" => "string"]]
                ],
                "requestBody" => [
                    "required" => true,
                    "content" => ["application/json" => ["schema" => ["type" => "object"]]]
                ],
                "responses" => [
                    "200" => ["description" => "Discount updated successfully"]
                ]
            ],
            "delete" => [
                "tags" => ["Marketing & Discounts"],
                "summary" => "Delete Promotional Discount Code",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["name" => "id", "in" => "path", "required" => true, "schema" => ["type" => "string"]]
                ],
                "responses" => [
                    "200" => ["description" => "Discount code deleted successfully"]
                ]
            ]
        ],
        "/offers" => [
            "post" => [
                "tags" => ["Marketing & Discounts"],
                "summary" => "Create Promotional Offer Campaign",
                "description" => "Creates bundle offer campaign and links products with promotional pricing in `offer_items`.",
                "security" => [["BearerAuth" => []]],
                "requestBody" => [
                    "required" => true,
                    "content" => [
                        "application/json" => [
                            "schema" => [
                                "type" => "object",
                                "required" => ["name", "ends_at", "items"],
                                "properties" => [
                                    "name" => ["type" => "string", "example" => "Weekend Flash Sale"],
                                    "badge_label" => ["type" => "string", "example" => "50% Off Flash"],
                                    "banner_text" => ["type" => "string", "example" => "Save big on studio essentials this weekend only!"],
                                    "ends_at" => ["type" => "string", "format" => "date-time", "example" => "2026-12-31 23:59:59"],
                                    "items" => [
                                        "type" => "array",
                                        "items" => [
                                            "type" => "object",
                                            "required" => ["product_id", "discount_price_usd"],
                                            "properties" => [
                                                "product_id" => ["type" => "string"],
                                                "discount_price_usd" => ["type" => "number", "example" => 49.00],
                                                "offer_stock" => ["type" => "integer", "example" => 50]
                                            ]
                                        ]
                                    ]
                                ]
                            ]
                        ]
                    ]
                ],
                "responses" => [
                    "201" => ["description" => "Offer campaign created successfully"]
                ]
            ]
        ],

        // ==================== DASHBOARD & USER DATA CRUD ====================
        "/dashboard" => [
            "get" => [
                "tags" => ["Dashboard & Overview"],
                "summary" => "User Dashboard Overview & Aggregate Metrics",
                "description" => "Aggregates user profile, total spend in USD/TZS, order count, library item count, and recent transactions.",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["\$ref" => "#/components/parameters/UserEmailHeader"],
                    ["\$ref" => "#/components/parameters/UserIdHeader"]
                ],
                "responses" => [
                    "200" => ["description" => "User dashboard data", "content" => ["application/json" => ["schema" => ["\$ref" => "#/components/schemas/UserDashboardResponse"]]]]
                ]
            ]
        ],
        "/user/dashboard" => [
            "get" => [
                "tags" => ["Dashboard & Overview"],
                "summary" => "User Dashboard Overview (Alias)",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["\$ref" => "#/components/parameters/UserEmailHeader"],
                    ["\$ref" => "#/components/parameters/UserIdHeader"]
                ],
                "responses" => [
                    "200" => ["description" => "User dashboard data", "content" => ["application/json" => ["schema" => ["\$ref" => "#/components/schemas/UserDashboardResponse"]]]]
                ]
            ]
        ],

        // ==================== DASHBOARD LIBRARY CRUD ====================
        "/dashboard/library" => [
            "get" => [
                "tags" => ["Dashboard Library"],
                "summary" => "List Purchased Kits & Digital Products",
                "description" => "Returns list of purchased sound kits, software plugins, sample packs, audio preview links, and download quotas.",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["\$ref" => "#/components/parameters/UserEmailHeader"],
                    ["\$ref" => "#/components/parameters/UserIdHeader"]
                ],
                "responses" => [
                    "200" => ["description" => "List of digital assets owned by user"]
                ]
            ],
            "post" => [
                "tags" => ["Dashboard Library"],
                "summary" => "Grant / Add Product to User Library",
                "description" => "Admin/gateway grant of digital access to a product. Dispatches `library.item_granted` webhook.",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["\$ref" => "#/components/parameters/UserEmailHeader"],
                    ["\$ref" => "#/components/parameters/UserIdHeader"]
                ],
                "requestBody" => [
                    "required" => true,
                    "content" => [
                        "application/json" => [
                            "schema" => [
                                "type" => "object",
                                "required" => ["product_id"],
                                "properties" => [
                                    "product_id" => ["type" => "string", "example" => "prod_uuid_here"],
                                    "order_id" => ["type" => "string", "example" => "ord_manual_grant"]
                                ]
                            ]
                        ]
                    ]
                ],
                "responses" => [
                    "201" => ["description" => "Product granted to library successfully"],
                    "404" => ["description" => "Product not found"],
                    "422" => ["description" => "Validation error"]
                ]
            ]
        ],
        "/dashboard/library/{id}/download" => [
            "patch" => [
                "tags" => ["Dashboard Library"],
                "summary" => "Increment Download Counter & Return Secure Download Link",
                "description" => "Tracks download attempt, updates `last_downloaded_at`, and returns direct digital asset link. Dispatches `library.downloaded` webhook.",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["name" => "id", "in" => "path", "required" => true, "schema" => ["type" => "string"]],
                    ["\$ref" => "#/components/parameters/UserEmailHeader"],
                    ["\$ref" => "#/components/parameters/UserIdHeader"]
                ],
                "responses" => [
                    "200" => ["description" => "Download link returned and download count incremented"],
                    "404" => ["description" => "Library item not found"]
                ]
            ]
        ],
        "/dashboard/library/{id}" => [
            "delete" => [
                "tags" => ["Dashboard Library"],
                "summary" => "Revoke / Remove Access from User Library",
                "description" => "Deletes product from user library access list. Dispatches `library.item_revoked` webhook.",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["name" => "id", "in" => "path", "required" => true, "schema" => ["type" => "string"]],
                    ["\$ref" => "#/components/parameters/UserEmailHeader"],
                    ["\$ref" => "#/components/parameters/UserIdHeader"]
                ],
                "responses" => [
                    "200" => ["description" => "Library item revoked successfully"],
                    "404" => ["description" => "Library item not found"]
                ]
            ]
        ],

        // ==================== DASHBOARD ORDERS CRUD ====================
        "/dashboard/orders" => [
            "get" => [
                "tags" => ["Dashboard Orders"],
                "summary" => "List User Orders & Purchase History",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["name" => "page", "in" => "query", "schema" => ["type" => "integer", "default" => 1]],
                    ["name" => "limit", "in" => "query", "schema" => ["type" => "integer", "default" => 20]],
                    ["\$ref" => "#/components/parameters/UserEmailHeader"],
                    ["\$ref" => "#/components/parameters/UserIdHeader"]
                ],
                "responses" => [
                    "200" => ["description" => "User order history with line items and invoice links"]
                ]
            ],
            "post" => [
                "tags" => ["Dashboard Orders"],
                "summary" => "Create Order / User Checkout",
                "description" => "Executes full checkout transaction for user: reserves stock, applies discounts, creates order and line items.",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["\$ref" => "#/components/parameters/UserEmailHeader"],
                    ["\$ref" => "#/components/parameters/UserIdHeader"]
                ],
                "requestBody" => [
                    "required" => true,
                    "content" => [
                        "application/json" => [
                            "schema" => [
                                "type" => "object",
                                "required" => ["customer_name", "billing_email", "currency", "items"],
                                "properties" => [
                                    "customer_name" => ["type" => "string", "example" => "Rashid Ally"],
                                    "billing_email" => ["type" => "string", "format" => "email", "example" => "rashid@ak23studikit.com"],
                                    "currency" => ["type" => "string", "enum" => ["USD", "TZS"], "example" => "USD"],
                                    "items" => [
                                        "type" => "array",
                                        "items" => [
                                            "type" => "object",
                                            "required" => ["product_id", "quantity"],
                                            "properties" => [
                                                "product_id" => ["type" => "string"],
                                                "quantity" => ["type" => "integer", "example" => 1]
                                            ]
                                        ]
                                    ]
                                ]
                            ]
                        ]
                    ]
                ],
                "responses" => [
                    "201" => ["description" => "Order created successfully"],
                    "409" => ["description" => "Stock reservation conflict"]
                ]
            ]
        ],
        "/dashboard/orders/{id}" => [
            "get" => [
                "tags" => ["Dashboard Orders"],
                "summary" => "Get User Order Invoice & Line Item Breakdown",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["name" => "id", "in" => "path", "required" => true, "schema" => ["type" => "string"]],
                    ["\$ref" => "#/components/parameters/UserEmailHeader"],
                    ["\$ref" => "#/components/parameters/UserIdHeader"]
                ],
                "responses" => [
                    "200" => ["description" => "Order invoice details"],
                    "404" => ["description" => "Order not found"]
                ]
            ],
            "patch" => [
                "tags" => ["Dashboard Orders"],
                "summary" => "Update Notes or Contact on Pending Order",
                "description" => "Permits user to update contact phone or delivery notes while order is in pending status.",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["name" => "id", "in" => "path", "required" => true, "schema" => ["type" => "string"]],
                    ["\$ref" => "#/components/parameters/UserEmailHeader"],
                    ["\$ref" => "#/components/parameters/UserIdHeader"]
                ],
                "requestBody" => [
                    "required" => true,
                    "content" => [
                        "application/json" => [
                            "schema" => [
                                "type" => "object",
                                "properties" => [
                                    "phone_number" => ["type" => "string", "example" => "+255768123456"],
                                    "notes" => ["type" => "string", "example" => "Please deliver activation key to studio manager."]
                                ]
                            ]
                        ]
                    ]
                ],
                "responses" => [
                    "200" => ["description" => "Order notes updated successfully"],
                    "404" => ["description" => "Order not found"],
                    "409" => ["description" => "Order cannot be modified (not pending)"]
                ]
            ],
            "delete" => [
                "tags" => ["Dashboard Orders"],
                "summary" => "Cancel Pending Order & Release Inventory Stock",
                "description" => "Cancels a pending order, restores reserved product quantities, and dispatches `order.cancelled` webhook.",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["name" => "id", "in" => "path", "required" => true, "schema" => ["type" => "string"]],
                    ["\$ref" => "#/components/parameters/UserEmailHeader"],
                    ["\$ref" => "#/components/parameters/UserIdHeader"]
                ],
                "responses" => [
                    "200" => ["description" => "Order cancelled and inventory restored"],
                    "404" => ["description" => "Order not found"],
                    "409" => ["description" => "Order cannot be cancelled (already paid/completed)"]
                ]
            ]
        ],

        // ==================== AFFILIATE PROGRAM CRUD ====================
        "/affiliate" => [
            "get" => [
                "tags" => ["Affiliate Program"],
                "summary" => "Get Affiliate Profile, Tier Progress & Performance Metrics",
                "description" => "Returns earnings balances (pending, paid, total), tier commission rate, progress to next tier, recent 10 referrals, recent 10 sales, and payout preferences.",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["\$ref" => "#/components/parameters/UserEmailHeader"],
                    ["\$ref" => "#/components/parameters/UserIdHeader"]
                ],
                "responses" => [
                    "200" => ["description" => "Affiliate profile details returned"]
                ]
            ],
            "post" => [
                "tags" => ["Affiliate Program"],
                "summary" => "Activate / Enroll in Affiliate Program",
                "description" => "Enrolls user as an affiliate partner, generates a unique referral code (`AK23-XXXX`), assigns Starter tier (20%), and sets `users.is_creator = 1`. Dispatches `affiliate.activated` webhook.",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["\$ref" => "#/components/parameters/UserEmailHeader"],
                    ["\$ref" => "#/components/parameters/UserIdHeader"]
                ],
                "requestBody" => [
                    "required" => false,
                    "content" => [
                        "application/json" => [
                            "schema" => [
                                "type" => "object",
                                "properties" => [
                                    "payout_method" => ["type" => "string", "enum" => ["mpesa", "airtel_money", "bank_transfer", "paypal"], "default" => "mpesa"],
                                    "payout_details" => [
                                        "type" => "object",
                                        "properties" => [
                                            "phone" => ["type" => "string", "example" => "+255755123456"],
                                            "name" => ["type" => "string", "example" => "Hamisi Juma"]
                                        ]
                                    ]
                                ]
                            ]
                        ]
                    ]
                ],
                "responses" => [
                    "201" => ["description" => "Affiliate account enrolled successfully"],
                    "409" => ["description" => "User is already enrolled as an affiliate"]
                ]
            ],
            "patch" => [
                "tags" => ["Affiliate Program"],
                "summary" => "Update Payout Method & Account Details",
                "description" => "Updates payout channel (M-Pesa, Airtel Money, Bank Transfer, PayPal) and receiving account details.",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["\$ref" => "#/components/parameters/UserEmailHeader"],
                    ["\$ref" => "#/components/parameters/UserIdHeader"]
                ],
                "requestBody" => [
                    "required" => true,
                    "content" => [
                        "application/json" => [
                            "schema" => [
                                "type" => "object",
                                "properties" => [
                                    "payout_method" => ["type" => "string", "enum" => ["mpesa", "airtel_money", "bank_transfer", "paypal"]],
                                    "payout_details" => ["type" => "object"]
                                ]
                            ]
                        ]
                    ]
                ],
                "responses" => [
                    "200" => ["description" => "Payout settings updated successfully"],
                    "404" => ["description" => "Affiliate record not found"]
                ]
            ],
            "delete" => [
                "tags" => ["Affiliate Program"],
                "summary" => "Suspend Affiliate Partner Account",
                "description" => "Suspends affiliate partner account and stops referral accrual. Dispatches `affiliate.suspended` webhook.",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["\$ref" => "#/components/parameters/UserEmailHeader"],
                    ["\$ref" => "#/components/parameters/UserIdHeader"]
                ],
                "responses" => [
                    "200" => ["description" => "Affiliate account suspended successfully"],
                    "404" => ["description" => "Affiliate record not found"]
                ]
            ]
        ],
        "/affiliate/payout" => [
            "post" => [
                "tags" => ["Affiliate Program"],
                "summary" => "Request Commission Payout Withdrawal",
                "description" => "Requests payout withdrawal from accrued pending earnings. Enforces $10.00 minimum threshold, validates available balance with database row locks (`SELECT ... FOR UPDATE`), creates payout record in `affiliate_payouts`, and dispatches `affiliate.payout_requested` webhook.",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["\$ref" => "#/components/parameters/UserEmailHeader"],
                    ["\$ref" => "#/components/parameters/UserIdHeader"]
                ],
                "requestBody" => [
                    "required" => true,
                    "content" => [
                        "application/json" => [
                            "schema" => [
                                "type" => "object",
                                "required" => ["amount"],
                                "properties" => [
                                    "amount" => ["type" => "number", "example" => 50.00, "description" => "Amount in USD (min $10.00)"],
                                    "payout_method" => ["type" => "string", "enum" => ["mpesa", "airtel_money", "bank_transfer", "paypal"]],
                                    "payout_details" => ["type" => "object"]
                                ]
                            ]
                        ]
                    ]
                ],
                "responses" => [
                    "201" => ["description" => "Payout request submitted successfully"],
                    "409" => ["description" => "Insufficient pending balance"],
                    "422" => ["description" => "Amount below minimum threshold ($10.00)"]
                ]
            ]
        ],

        // ==================== DASHBOARD SETTINGS CRUD ====================
        "/dashboard/settings" => [
            "get" => [
                "tags" => ["Dashboard Settings"],
                "summary" => "Get User Settings, Preferences & Security Flags",
                "description" => "Returns user personal profile, display preferences (language, currency), security flags (has_password, is_verified), and live system exchange rates.",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["\$ref" => "#/components/parameters/UserEmailHeader"],
                    ["\$ref" => "#/components/parameters/UserIdHeader"]
                ],
                "responses" => [
                    "200" => ["description" => "User settings and system preferences returned"]
                ]
            ],
            "put" => [
                "tags" => ["Dashboard Settings"],
                "summary" => "Update Profile & Preferences",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["\$ref" => "#/components/parameters/UserEmailHeader"],
                    ["\$ref" => "#/components/parameters/UserIdHeader"]
                ],
                "requestBody" => [
                    "required" => true,
                    "content" => [
                        "application/json" => [
                            "schema" => [
                                "type" => "object",
                                "properties" => [
                                    "full_name" => ["type" => "string", "example" => "Juma Hamisi"],
                                    "phone_number" => ["type" => "string", "example" => "+255755123456"],
                                    "country" => ["type" => "string", "example" => "Tanzania"],
                                    "city" => ["type" => "string", "example" => "Dar es Salaam"],
                                    "preferred_currency" => ["type" => "string", "example" => "TZS"],
                                    "preferred_language" => ["type" => "string", "example" => "sw"]
                                ]
                            ]
                        ]
                    ]
                ],
                "responses" => [
                    "200" => ["description" => "Settings updated successfully"]
                ]
            ],
            "patch" => [
                "tags" => ["Dashboard Settings"],
                "summary" => "Partially Update Profile & Preferences",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["\$ref" => "#/components/parameters/UserEmailHeader"],
                    ["\$ref" => "#/components/parameters/UserIdHeader"]
                ],
                "requestBody" => [
                    "required" => true,
                    "content" => ["application/json" => ["schema" => ["type" => "object"]]]
                ],
                "responses" => [
                    "200" => ["description" => "Settings updated successfully"]
                ]
            ],
            "delete" => [
                "tags" => ["Dashboard Settings"],
                "summary" => "Reset Preferences to System Defaults",
                "description" => "Resets user language and currency preferences back to system default values (`sw` and `TZS`).",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["\$ref" => "#/components/parameters/UserEmailHeader"],
                    ["\$ref" => "#/components/parameters/UserIdHeader"]
                ],
                "responses" => [
                    "200" => ["description" => "Preferences reset to system defaults"]
                ]
            ]
        ],
        "/dashboard/settings/password" => [
            "post" => [
                "tags" => ["Dashboard Settings"],
                "summary" => "Update Account Password",
                "description" => "Verifies existing password hash and securely updates password with bcrypt (cost 12). Dispatches `user.password_updated` webhook.",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["\$ref" => "#/components/parameters/UserEmailHeader"],
                    ["\$ref" => "#/components/parameters/UserIdHeader"]
                ],
                "requestBody" => [
                    "required" => true,
                    "content" => [
                        "application/json" => [
                            "schema" => [
                                "type" => "object",
                                "required" => ["new_password"],
                                "properties" => [
                                    "current_password" => ["type" => "string", "example" => "OldSecretP@ss123"],
                                    "new_password" => ["type" => "string", "example" => "NewStrongP@ss2026!"]
                                ]
                            ]
                        ]
                    ]
                ],
                "responses" => [
                    "200" => ["description" => "Password updated successfully"],
                    "401" => ["description" => "Incorrect current password"],
                    "422" => ["description" => "Password length validation error"]
                ]
            ]
        ],
        "/user/profile" => [
            "put" => [
                "tags" => ["User Profile & Data"],
                "summary" => "Update User Profile Details",
                "description" => "Updates user contact information, shipping address, and currency/language preferences using delegated identity.",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["\$ref" => "#/components/parameters/UserEmailHeader"],
                    ["\$ref" => "#/components/parameters/UserIdHeader"]
                ],
                "requestBody" => [
                    "required" => true,
                    "content" => [
                        "application/json" => [
                            "schema" => [
                                "type" => "object",
                                "properties" => [
                                    "full_name" => ["type" => "string", "example" => "Baraka Mwangi"],
                                    "phone_number" => ["type" => "string", "example" => "+255755123456"],
                                    "country" => ["type" => "string", "example" => "Tanzania"],
                                    "city" => ["type" => "string", "example" => "Dar es Salaam"],
                                    "preferred_currency" => ["type" => "string", "example" => "TZS"],
                                    "preferred_language" => ["type" => "string", "example" => "sw"]
                                ]
                            ]
                        ]
                    ]
                ],
                "responses" => [
                    "200" => ["description" => "User profile updated successfully"]
                ]
            ],
            "patch" => [
                "tags" => ["User Profile & Data"],
                "summary" => "Partially Update User Profile Details",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["\$ref" => "#/components/parameters/UserEmailHeader"],
                    ["\$ref" => "#/components/parameters/UserIdHeader"]
                ],
                "requestBody" => [
                    "required" => true,
                    "content" => ["application/json" => ["schema" => ["type" => "object"]]]
                ],
                "responses" => [
                    "200" => ["description" => "User profile updated successfully"]
                ]
            ]
        ],
        "/user/account" => [
            "delete" => [
                "tags" => ["User Profile & Data"],
                "summary" => "Deactivate Account & Anonymize PII Data",
                "description" => "Deactivates account and anonymizes personal data in compliance with GDPR and privacy standards.",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["\$ref" => "#/components/parameters/UserEmailHeader"],
                    ["\$ref" => "#/components/parameters/UserIdHeader"]
                ],
                "responses" => [
                    "200" => ["description" => "User account deactivated and anonymized"]
                ]
            ]
        ],

        // ==================== WEBHOOKS MANAGEMENT CUD ====================
        "/webhooks" => [
            "get" => [
                "tags" => ["Webhooks Engine"],
                "summary" => "List Active Webhook Subscriptions",
                "security" => [["BearerAuth" => []]],
                "responses" => [
                    "200" => ["description" => "List of registered webhook subscriptions for authenticated client"]
                ]
            ]
        ],
        "/webhooks/subscribe" => [
            "post" => [
                "tags" => ["Webhooks Engine"],
                "summary" => "Register Webhook Subscription",
                "description" => "Registers a target URL and subscribed domain events, returning a secure HMAC-SHA256 verification key.",
                "security" => [["BearerAuth" => []]],
                "requestBody" => [
                    "required" => true,
                    "content" => [
                        "application/json" => [
                            "schema" => [
                                "type" => "object",
                                "required" => ["target_url", "events"],
                                "properties" => [
                                    "target_url" => ["type" => "string", "format" => "uri", "example" => "https://my-command-center.com/api/webhooks"],
                                    "events" => [
                                        "type" => "array",
                                        "items" => ["type" => "string"],
                                        "example" => ["order.created", "order.paid", "inventory.low_stock"]
                                    ],
                                    "secret_key" => ["type" => "string", "example" => "whsec_optional_custom_secret"]
                                ]
                            ]
                        ]
                    ]
                ],
                "responses" => [
                    "201" => ["description" => "Webhook subscription registered successfully"]
                ]
            ]
        ],
        "/webhooks/{id}" => [
            "put" => [
                "tags" => ["Webhooks Engine"],
                "summary" => "Update Webhook Subscription Endpoint / Events",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["name" => "id", "in" => "path", "required" => true, "schema" => ["type" => "integer"]]
                ],
                "requestBody" => [
                    "required" => true,
                    "content" => ["application/json" => ["schema" => ["type" => "object"]]]
                ],
                "responses" => [
                    "200" => ["description" => "Webhook subscription updated successfully"]
                ]
            ],
            "patch" => [
                "tags" => ["Webhooks Engine"],
                "summary" => "Toggle Status or Update Events",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["name" => "id", "in" => "path", "required" => true, "schema" => ["type" => "integer"]]
                ],
                "requestBody" => [
                    "required" => true,
                    "content" => ["application/json" => ["schema" => ["type" => "object"]]]
                ],
                "responses" => [
                    "200" => ["description" => "Webhook subscription updated successfully"]
                ]
            ],
            "delete" => [
                "tags" => ["Webhooks Engine"],
                "summary" => "Revoke Webhook Subscription",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["name" => "id", "in" => "path", "required" => true, "schema" => ["type" => "integer"]]
                ],
                "responses" => [
                    "200" => ["description" => "Webhook subscription deleted successfully"]
                ]
            ]
        ],
        "/webhooks/dispatch-test" => [
            "post" => [
                "tags" => ["Webhooks Engine"],
                "summary" => "Test Webhook Dispatch",
                "security" => [["BearerAuth" => []]],
                "requestBody" => [
                    "required" => true,
                    "content" => [
                        "application/json" => [
                            "schema" => [
                                "type" => "object",
                                "properties" => [
                                    "event" => ["type" => "string", "example" => "order.created"],
                                    "data" => ["type" => "object", "example" => ["test" => true, "order_id" => "ord_demo_123"]]
                                ]
                            ]
                        ]
                    ]
                ],
                "responses" => [
                    "200" => ["description" => "Dispatch completed and response status returned"]
                ]
            ]
        ],

        // ==================== GROWTH ECOSYSTEM ====================
        "/ecosystem/affiliate/register-click" => [
            "post" => [
                "tags" => ["Marketing & Discounts"],
                "summary" => "Register Affiliate Click Tracking Pixel",
                "requestBody" => [
                    "required" => true,
                    "content" => [
                        "application/json" => [
                            "schema" => [
                                "type" => "object",
                                "required" => ["affiliate_code"],
                                "properties" => [
                                    "affiliate_code" => ["type" => "string", "example" => "AK23_PRO_STUDIO"],
                                    "landing_page" => ["type" => "string", "example" => "/products/vocal-master"],
                                    "referrer_url" => ["type" => "string", "example" => "https://instagram.com/p/abc"]
                                ]
                            ]
                        ]
                    ]
                ],
                "responses" => [
                    "201" => ["description" => "Affiliate conversion tracking pixel recorded"]
                ]
            ]
        ],
        "/ecosystem/reviews/submit" => [
            "post" => [
                "tags" => ["Marketing & Discounts"],
                "summary" => "Submit Customer Product Review",
                "requestBody" => [
                    "required" => true,
                    "content" => [
                        "application/json" => [
                            "schema" => [
                                "type" => "object",
                                "required" => ["product_id", "customer_name", "message", "rating"],
                                "properties" => [
                                    "product_id" => ["type" => "string"],
                                    "customer_name" => ["type" => "string", "example" => "Mwangi J."],
                                    "message" => ["type" => "string", "example" => "Exceptional vocal clarity and presets."],
                                    "rating" => ["type" => "integer", "minimum" => 1, "maximum" => 5, "example" => 5],
                                    "country_name" => ["type" => "string", "example" => "Kenya"]
                                ]
                            ]
                        ]
                    ]
                ],
                "responses" => [
                    "201" => ["description" => "Review submitted and queued for moderation"]
                ]
            ]
        ],
        "/ecosystem/share/track" => [
            "post" => [
                "tags" => ["Marketing & Discounts"],
                "summary" => "Track Viral Social Loop Share",
                "requestBody" => [
                    "required" => true,
                    "content" => [
                        "application/json" => [
                            "schema" => [
                                "type" => "object",
                                "required" => ["product_ids"],
                                "properties" => [
                                    "product_ids" => ["type" => "array", "items" => ["type" => "string"]],
                                    "order_id" => ["type" => "string"]
                                ]
                            ]
                        ]
                    ]
                ],
                "responses" => [
                    "201" => ["description" => "Social share link generated"]
                ]
            ]
        ],
        "/ecosystem/ads/campaigns" => [
            "get" => [
                "tags" => ["Marketing & Viral Sharing"],
                "summary" => "List Targeted Active Ad Campaigns",
                "parameters" => [
                    ["name" => "platform", "in" => "query", "schema" => ["type" => "string", "example" => "instagram"]],
                    ["name" => "limit", "in" => "query", "schema" => ["type" => "integer", "default" => 10]]
                ],
                "responses" => [
                    "200" => ["description" => "Active ad campaigns returned"]
                ]
            ]
        ],

        // ==================== STOREFRONT & CATALOG ====================
        "/categories" => [
            "get" => [
                "tags" => ["Storefront & Catalog"],
                "summary" => "List All Product Categories",
                "description" => "Retrieves active categories with nested subcategories and product counts.",
                "responses" => [
                    "200" => ["description" => "Categories tree returned successfully"]
                ]
            ]
        ],
        "/categories/{id}" => [
            "get" => [
                "tags" => ["Storefront & Catalog"],
                "summary" => "Get Category Details with Featured Products",
                "parameters" => [
                    ["name" => "id", "in" => "path", "required" => true, "schema" => ["type" => "string"]]
                ],
                "responses" => [
                    "200" => ["description" => "Category and featured products returned"],
                    "404" => ["description" => "Category not found"]
                ]
            ]
        ],
        "/products" => [
            "get" => [
                "tags" => ["Storefront & Catalog"],
                "summary" => "Storefront Product Catalog",
                "description" => "Filterable catalog by category, price, search, sorting, and pagination.",
                "parameters" => [
                    ["name" => "category", "in" => "query", "schema" => ["type" => "string"]],
                    ["name" => "search", "in" => "query", "schema" => ["type" => "string"]],
                    ["name" => "min_price", "in" => "query", "schema" => ["type" => "number"]],
                    ["name" => "max_price", "in" => "query", "schema" => ["type" => "number"]],
                    ["name" => "sort", "in" => "query", "schema" => ["type" => "string", "enum" => ["newest", "price_low", "price_high", "rating", "popular"]]],
                    ["name" => "page", "in" => "query", "schema" => ["type" => "integer", "default" => 1]],
                    ["name" => "limit", "in" => "query", "schema" => ["type" => "integer", "default" => 20]]
                ],
                "responses" => [
                    "200" => ["description" => "Filtered product catalog returned"]
                ]
            ]
        ],
        "/products/search" => [
            "get" => [
                "tags" => ["Storefront & Catalog"],
                "summary" => "Instant Product Search & Autocomplete",
                "parameters" => [
                    ["name" => "q", "in" => "query", "required" => true, "schema" => ["type" => "string"]]
                ],
                "responses" => [
                    "200" => ["description" => "Search matches returned"]
                ]
            ]
        ],
        "/products/{id}" => [
            "get" => [
                "tags" => ["Storefront & Catalog"],
                "summary" => "Single Product Details with Audio Preview & Offers",
                "parameters" => [
                    ["name" => "id", "in" => "path", "required" => true, "schema" => ["type" => "string"]]
                ],
                "responses" => [
                    "200" => ["description" => "Product details with active promotional discounts and gallery images"],
                    "404" => ["description" => "Product not found"]
                ]
            ]
        ],

        // ==================== USER CART & FAVORITES ====================
        "/user/cart" => [
            "get" => [
                "tags" => ["Cart & Favorites"],
                "summary" => "Get Persisted User Cart",
                "description" => "Returns all items in user's cart with applied discount pricing and totals.",
                "responses" => [
                    "200" => ["description" => "Cart items and summary totals returned"]
                ]
            ],
            "post" => [
                "tags" => ["Cart & Favorites"],
                "summary" => "Add Product to Cart",
                "requestBody" => [
                    "required" => true,
                    "content" => ["application/json" => ["schema" => [
                        "type" => "object",
                        "required" => ["product_id"],
                        "properties" => [
                            "product_id" => ["type" => "string"],
                            "quantity" => ["type" => "integer", "default" => 1]
                        ]
                    ]]]
                ],
                "responses" => [
                    "200" => ["description" => "Item added/incremented in cart"]
                ]
            ],
            "delete" => [
                "tags" => ["Cart & Favorites"],
                "summary" => "Clear User Cart",
                "responses" => [
                    "200" => ["description" => "Cart emptied"]
                ]
            ]
        ],
        "/user/cart/{productId}" => [
            "put" => [
                "tags" => ["Cart & Favorites"],
                "summary" => "Update Cart Item Quantity",
                "parameters" => [
                    ["name" => "productId", "in" => "path", "required" => true, "schema" => ["type" => "string"]]
                ],
                "requestBody" => [
                    "required" => true,
                    "content" => ["application/json" => ["schema" => [
                        "type" => "object",
                        "required" => ["quantity"],
                        "properties" => [
                            "quantity" => ["type" => "integer"]
                        ]
                    ]]]
                ],
                "responses" => [
                    "200" => ["description" => "Cart item updated"]
                ]
            ],
            "delete" => [
                "tags" => ["Cart & Favorites"],
                "summary" => "Remove Item from Cart",
                "parameters" => [
                    ["name" => "productId", "in" => "path", "required" => true, "schema" => ["type" => "string"]]
                ],
                "responses" => [
                    "200" => ["description" => "Item removed from cart"]
                ]
            ]
        ],
        "/user/favorites" => [
            "get" => [
                "tags" => ["Cart & Favorites"],
                "summary" => "Get User Favorites (Wishlist)",
                "responses" => [
                    "200" => ["description" => "Favorited products returned"]
                ]
            ]
        ],
        "/user/favorites/toggle" => [
            "post" => [
                "tags" => ["Cart & Favorites"],
                "summary" => "Toggle Product in Favorites",
                "requestBody" => [
                    "required" => true,
                    "content" => ["application/json" => ["schema" => [
                        "type" => "object",
                        "required" => ["product_id"],
                        "properties" => [
                            "product_id" => ["type" => "string"]
                        ]
                    ]]]
                ],
                "responses" => [
                    "200" => ["description" => "Favorite status toggled"]
                ]
            ]
        ],
        "/user/favorites/{productId}" => [
            "delete" => [
                "tags" => ["Cart & Favorites"],
                "summary" => "Remove Product from Favorites",
                "parameters" => [
                    ["name" => "productId", "in" => "path", "required" => true, "schema" => ["type" => "string"]]
                ],
                "responses" => [
                    "200" => ["description" => "Favorite removed"]
                ]
            ]
        ],

        // ==================== MICROPHONE TEST ENGINE ====================
        "/mic-test/mics" => [
            "get" => [
                "tags" => ["Microphone Test Engine"],
                "summary" => "List Active Microphones for Sound Test",
                "parameters" => [
                    ["name" => "search", "in" => "query", "schema" => ["type" => "string"]],
                    ["name" => "min_price", "in" => "query", "schema" => ["type" => "number"]],
                    ["name" => "max_price", "in" => "query", "schema" => ["type" => "number"]],
                    ["name" => "sort_by", "in" => "query", "schema" => ["type" => "string", "enum" => ["created_at", "price", "name"]]],
                    ["name" => "page", "in" => "query", "schema" => ["type" => "integer", "default" => 1]],
                    ["name" => "per_page", "in" => "query", "schema" => ["type" => "integer", "default" => 12]]
                ],
                "responses" => [
                    "200" => ["description" => "Microphones list returned"]
                ]
            ]
        ],
        "/mic-test/mics/{id}" => [
            "get" => [
                "tags" => ["Microphone Test Engine"],
                "summary" => "Get Microphone Detail with Audio Test Clips",
                "parameters" => [
                    ["name" => "id", "in" => "path", "required" => true, "schema" => ["type" => "string"]]
                ],
                "responses" => [
                    "200" => ["description" => "Microphone specs, audio tests, and media clips returned"],
                    "404" => ["description" => "Microphone not found"]
                ]
            ]
        ],
        "/mic-test/stats" => [
            "get" => [
                "tags" => ["Microphone Test Engine"],
                "summary" => "Microphone Engine Statistics",
                "responses" => [
                    "200" => ["description" => "Total mics, audio tests, and recent mics returned"]
                ]
            ]
        ],
        "/mic-test/compare" => [
            "get" => [
                "tags" => ["Microphone Test Engine"],
                "summary" => "Side-by-Side Microphone Comparison",
                "parameters" => [
                    ["name" => "ids", "in" => "query", "schema" => ["type" => "string", "example" => "id1,id2"]],
                    ["name" => "mic1", "in" => "query", "schema" => ["type" => "string"]],
                    ["name" => "mic2", "in" => "query", "schema" => ["type" => "string"]]
                ],
                "responses" => [
                    "200" => ["description" => "Comparison data returned"]
                ]
            ]
        ],
        "/mic-test/brands" => [
            "get" => [
                "tags" => ["Microphone Test Engine"],
                "summary" => "List Available Microphone Brands",
                "responses" => [
                    "200" => ["description" => "Brand names returned"]
                ]
            ]
        ],
        "/mic-test/types" => [
            "get" => [
                "tags" => ["Microphone Test Engine"],
                "summary" => "List Microphone Types (Condenser, Dynamic, USB)",
                "responses" => [
                    "200" => ["description" => "Microphone types returned"]
                ]
            ]
        ],
        "/mic-test/test-types" => [
            "get" => [
                "tags" => ["Microphone Test Engine"],
                "summary" => "List Audio Test Categories (Vocal, Spoken Word, Acoustic)",
                "responses" => [
                    "200" => ["description" => "Test types with labels returned"]
                ]
            ]
        ],
        "/mic-test/toggle-status" => [
            "post" => [
                "tags" => ["Microphone Test Engine"],
                "summary" => "Admin Toggle Microphone Engine Visibility",
                "security" => [["BearerAuth" => []]],
                "requestBody" => [
                    "required" => true,
                    "content" => ["application/json" => ["schema" => [
                        "type" => "object",
                        "required" => ["id", "mic_test_active"],
                        "properties" => [
                            "id" => ["type" => "string"],
                            "mic_test_active" => ["type" => "integer", "enum" => [0, 1]]
                        ]
                    ]]]
                ],
                "responses" => [
                    "200" => ["description" => "Status toggled successfully"]
                ]
            ]
        ],

        // ==================== REVIEWS & CUSTOMER FEEDBACK ====================
        "/reviews" => [
            "get" => [
                "tags" => ["Reviews & Feedback"],
                "summary" => "Public Filterable Reviews & Ratings Aggregations",
                "parameters" => [
                    ["name" => "product_id", "in" => "query", "schema" => ["type" => "string"]],
                    ["name" => "filter", "in" => "query", "schema" => ["type" => "string", "enum" => ["all", "media", "5", "4", "3", "2", "1"]]],
                    ["name" => "tag", "in" => "query", "schema" => ["type" => "string"]],
                    ["name" => "search", "in" => "query", "schema" => ["type" => "string"]],
                    ["name" => "sort", "in" => "query", "schema" => ["type" => "string", "enum" => ["relevant", "newest", "rating_high", "rating_low", "media_first"]]],
                    ["name" => "limit", "in" => "query", "schema" => ["type" => "integer", "default" => 20]],
                    ["name" => "offset", "in" => "query", "schema" => ["type" => "integer", "default" => 0]]
                ],
                "responses" => [
                    "200" => ["description" => "Reviews list with full rating breakdown aggregations"]
                ]
            ],
            "post" => [
                "tags" => ["Reviews & Feedback"],
                "summary" => "Submit Customer Review",
                "requestBody" => [
                    "required" => true,
                    "content" => ["application/json" => ["schema" => [
                        "type" => "object",
                        "required" => ["product_id", "customer_name", "message", "rating"],
                        "properties" => [
                            "product_id" => ["type" => "string"],
                            "customer_name" => ["type" => "string"],
                            "customer_email" => ["type" => "string"],
                            "rating" => ["type" => "integer", "minimum" => 1, "maximum" => 5],
                            "message" => ["type" => "string"],
                            "variation" => ["type" => "string"],
                            "country_code" => ["type" => "string"],
                            "country_name" => ["type" => "string"],
                            "media" => ["type" => "array", "items" => ["type" => "string"]],
                            "tags" => ["type" => "array", "items" => ["type" => "string"]]
                        ]
                    ]]]
                ],
                "responses" => [
                    "201" => ["description" => "Review submitted for moderation"]
                ]
            ]
        ],
        "/reviews/vote" => [
            "post" => [
                "tags" => ["Reviews & Feedback"],
                "summary" => "Vote Review as Helpful",
                "requestBody" => [
                    "required" => true,
                    "content" => ["application/json" => ["schema" => [
                        "type" => "object",
                        "required" => ["review_id"],
                        "properties" => [
                            "review_id" => ["type" => "integer"]
                        ]
                    ]]]
                ],
                "responses" => [
                    "200" => ["description" => "Helpful vote recorded"]
                ]
            ]
        ],
        "/reviews/admin" => [
            "get" => [
                "tags" => ["Reviews & Feedback"],
                "summary" => "Admin Review Moderation List",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["name" => "status", "in" => "query", "schema" => ["type" => "string", "enum" => ["all", "pending", "approved", "rejected", "hidden"]]],
                    ["name" => "limit", "in" => "query", "schema" => ["type" => "integer", "default" => 50]],
                    ["name" => "offset", "in" => "query", "schema" => ["type" => "integer", "default" => 0]]
                ],
                "responses" => [
                    "200" => ["description" => "Admin reviews list returned"]
                ]
            ]
        ],
        "/reviews/{id}/status" => [
            "patch" => [
                "tags" => ["Reviews & Feedback"],
                "summary" => "Admin Moderate Review Status",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["name" => "id", "in" => "path", "required" => true, "schema" => ["type" => "integer"]]
                ],
                "requestBody" => [
                    "required" => true,
                    "content" => ["application/json" => ["schema" => [
                        "type" => "object",
                        "required" => ["status"],
                        "properties" => [
                            "status" => ["type" => "string", "enum" => ["approved", "rejected", "pending", "hidden"]],
                            "supplier_reply" => ["type" => "string"]
                        ]
                    ]]]
                ],
                "responses" => [
                    "200" => ["description" => "Review status updated"]
                ]
            ]
        ],
        "/reviews/{id}" => [
            "delete" => [
                "tags" => ["Reviews & Feedback"],
                "summary" => "Admin Delete Review",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["name" => "id", "in" => "path", "required" => true, "schema" => ["type" => "integer"]]
                ],
                "responses" => [
                    "200" => ["description" => "Review deleted"]
                ]
            ]
        ],

        // ==================== MARKETING & VIRAL SHARING ====================
        "/share/{token}" => [
            "get" => [
                "tags" => ["Marketing & Viral Sharing"],
                "summary" => "Resolve Social Share Token",
                "parameters" => [
                    ["name" => "token", "in" => "path", "required" => true, "schema" => ["type" => "string"]]
                ],
                "responses" => [
                    "200" => ["description" => "Shared products or order invoice returned"],
                    "404" => ["description" => "Shared link not found"]
                ]
            ]
        ],
        "/ads/track" => [
            "post" => [
                "tags" => ["Marketing & Viral Sharing"],
                "summary" => "Track Ad View, Click, or WhatsApp Engagement",
                "requestBody" => [
                    "required" => true,
                    "content" => ["application/json" => ["schema" => [
                        "type" => "object",
                        "required" => ["id", "action"],
                        "properties" => [
                            "id" => ["type" => "integer"],
                            "action" => ["type" => "string", "enum" => ["view", "click", "whatsapp_click"]]
                        ]
                    ]]]
                ],
                "responses" => [
                    "200" => ["description" => "Ad event recorded"]
                ]
            ]
        ],
        "/ads/campaigns" => [
            "post" => [
                "tags" => ["Marketing & Viral Sharing"],
                "summary" => "Admin Create Targeted Ad Campaign",
                "security" => [["BearerAuth" => []]],
                "requestBody" => [
                    "required" => true,
                    "content" => ["application/json" => ["schema" => [
                        "type" => "object",
                        "required" => ["title"],
                        "properties" => [
                            "title" => ["type" => "string"],
                            "platform" => ["type" => "string"],
                            "short_description" => ["type" => "string"],
                            "cta_text" => ["type" => "string"],
                            "cta_url" => ["type" => "string"],
                            "whatsapp_enabled" => ["type" => "integer", "enum" => [0, 1]],
                            "whatsapp_number" => ["type" => "string"],
                            "status" => ["type" => "string", "enum" => ["draft", "published", "archived"]]
                        ]
                    ]]]
                ],
                "responses" => [
                    "201" => ["description" => "Ad campaign created"]
                ]
            ]
        ],
        "/ads/campaigns/{id}" => [
            "put" => [
                "tags" => ["Marketing & Viral Sharing"],
                "summary" => "Admin Update Ad Campaign",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["name" => "id", "in" => "path", "required" => true, "schema" => ["type" => "integer"]]
                ],
                "responses" => [
                    "200" => ["description" => "Ad campaign updated"]
                ]
            ],
            "delete" => [
                "tags" => ["Marketing & Viral Sharing"],
                "summary" => "Admin Delete Ad Campaign",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["name" => "id", "in" => "path", "required" => true, "schema" => ["type" => "integer"]]
                ],
                "responses" => [
                    "200" => ["description" => "Ad campaign deleted"]
                ]
            ]
        ],

        // ==================== SITE SETTINGS & CONTENT CMS ====================
        "/site/settings" => [
            "get" => [
                "tags" => ["Site & System"],
                "summary" => "Get Public Site Settings & Exchange Rates",
                "responses" => [
                    "200" => ["description" => "Site name, logo, contact, currencies, and exchange rates returned"]
                ]
            ],
            "put" => [
                "tags" => ["Site & System"],
                "summary" => "Admin Update Site Settings",
                "security" => [["BearerAuth" => []]],
                "requestBody" => [
                    "required" => true,
                    "content" => ["application/json" => ["schema" => ["type" => "object"]]]
                ],
                "responses" => [
                    "200" => ["description" => "Settings updated successfully"]
                ]
            ]
        ],
        "/site/content" => [
            "get" => [
                "tags" => ["Site & System"],
                "summary" => "Get Dynamic CMS Content Blocks",
                "responses" => [
                    "200" => ["description" => "Dynamic sections and content blocks returned"]
                ]
            ],
            "put" => [
                "tags" => ["Site & System"],
                "summary" => "Admin Update CMS Content Block",
                "security" => [["BearerAuth" => []]],
                "requestBody" => [
                    "required" => true,
                    "content" => ["application/json" => ["schema" => [
                        "type" => "object",
                        "required" => ["section_key", "content_key", "content_value"],
                        "properties" => [
                            "section_key" => ["type" => "string"],
                            "content_key" => ["type" => "string"],
                            "content_value" => ["type" => "string"]
                        ]
                    ]]]
                ],
                "responses" => [
                    "200" => ["description" => "Content updated"]
                ]
            ]
        ],

        // ==================== ANALYTICS & TELEMETRY ====================
        "/analytics/track" => [
            "post" => [
                "tags" => ["Analytics & Telemetry"],
                "summary" => "Log Analytics Session, Pageview, or Event",
                "requestBody" => [
                    "required" => true,
                    "content" => ["application/json" => ["schema" => [
                        "type" => "object",
                        "properties" => [
                            "action" => ["type" => "string", "enum" => ["session", "pageview", "event"]],
                            "category" => ["type" => "string"],
                            "event_action" => ["type" => "string"],
                            "url" => ["type" => "string"],
                            "label" => ["type" => "string"]
                        ]
                    ]]]
                ],
                "responses" => [
                    "200" => ["description" => "Analytics telemetry recorded"]
                ]
            ]
        ],
        "/analytics/stats" => [
            "get" => [
                "tags" => ["Analytics & Telemetry"],
                "summary" => "Admin Aggregated Analytics Traffic & Device Stats",
                "security" => [["BearerAuth" => []]],
                "parameters" => [
                    ["name" => "days", "in" => "query", "schema" => ["type" => "integer", "default" => 30]]
                ],
                "responses" => [
                    "200" => ["description" => "Analytics report by source, country, and device"]
                ]
            ]
        ],

        // ==================== PAYMENTS & CHECKOUT ====================
        "/orders/validate-coupon" => [
            "post" => [
                "tags" => ["Payments & Checkout"],
                "summary" => "Validate Promotional Coupon Code",
                "requestBody" => [
                    "required" => true,
                    "content" => ["application/json" => ["schema" => [
                        "type" => "object",
                        "required" => ["code"],
                        "properties" => [
                            "code" => ["type" => "string"]
                        ]
                    ]]]
                ],
                "responses" => [
                    "200" => ["description" => "Coupon valid with discount percentage or fixed value"],
                    "404" => ["description" => "Invalid or expired coupon"]
                ]
            ]
        ],
        "/payments/selcom/checkout" => [
            "post" => [
                "tags" => ["Payments & Checkout"],
                "summary" => "Generate Selcom Hosted Checkout URL (Cards / Masterpass)",
                "requestBody" => [
                    "required" => true,
                    "content" => ["application/json" => ["schema" => [
                        "type" => "object",
                        "required" => ["order_id", "buyer_email", "buyer_name", "buyer_phone"],
                        "properties" => [
                            "order_id" => ["type" => "string"],
                            "buyer_email" => ["type" => "string"],
                            "buyer_name" => ["type" => "string"],
                            "buyer_phone" => ["type" => "string"]
                        ]
                    ]]]
                ],
                "responses" => [
                    "200" => ["description" => "Hosted payment gateway URL returned"]
                ]
            ]
        ],
        "/payments/selcom/push" => [
            "post" => [
                "tags" => ["Payments & Checkout"],
                "summary" => "Initiate USSD Mobile Money Push (M-Pesa, TigoPesa, AirtelMoney, Halopesa)",
                "requestBody" => [
                    "required" => true,
                    "content" => ["application/json" => ["schema" => [
                        "type" => "object",
                        "required" => ["order_id", "phone"],
                        "properties" => [
                            "order_id" => ["type" => "string"],
                            "phone" => ["type" => "string"]
                        ]
                    ]]]
                ],
                "responses" => [
                    "200" => ["description" => "USSD push request triggered"]
                ]
            ]
        ],
        "/payments/selcom/query/{orderId}" => [
            "get" => [
                "tags" => ["Payments & Checkout"],
                "summary" => "Query Selcom Payment Status",
                "parameters" => [
                    ["name" => "orderId", "in" => "path", "required" => true, "schema" => ["type" => "string"]]
                ],
                "responses" => [
                    "200" => ["description" => "Current payment status returned"]
                ]
            ]
        ],
        "/payments/cash" => [
            "post" => [
                "tags" => ["Payments & Checkout"],
                "summary" => "Record Cash Payment for Order",
                "requestBody" => [
                    "required" => true,
                    "content" => ["application/json" => ["schema" => [
                        "type" => "object",
                        "required" => ["order_id"],
                        "properties" => [
                            "order_id" => ["type" => "string"],
                            "user_id" => ["type" => "string"]
                        ]
                    ]]]
                ],
                "responses" => [
                    "201" => ["description" => "Cash receipt recorded"]
                ]
            ]
        ],

        // ==================== USER AUTHENTICATION ====================
        "/auth/me" => [
            "get" => [
                "tags" => ["User Authentication"],
                "summary" => "Get Authenticated User Session or JWT Identity",
                "responses" => [
                    "200" => ["description" => "Current login status and user profile returned"]
                ]
            ]
        ],
        "/auth/google" => [
            "post" => [
                "tags" => ["User Authentication"],
                "summary" => "Google Identity Services OAuth Token Exchange",
                "description" => "Receives Google ID token credential, verifies with Google endpoint, links user, and issues a 7-day stateless JWT.",
                "requestBody" => [
                    "required" => true,
                    "content" => ["application/json" => ["schema" => [
                        "type" => "object",
                        "required" => ["credential"],
                        "properties" => [
                            "credential" => ["type" => "string"]
                        ]
                    ]]]
                ],
                "responses" => [
                    "200" => ["description" => "User authenticated and JWT issued"]
                ]
            ]
        ],
        "/auth/login" => [
            "post" => [
                "tags" => ["User Authentication"],
                "summary" => "Email & Password Authentication Gateway",
                "requestBody" => [
                    "required" => true,
                    "content" => ["application/json" => ["schema" => [
                        "type" => "object",
                        "required" => ["email", "password"],
                        "properties" => [
                            "email" => ["type" => "string"],
                            "password" => ["type" => "string"]
                        ]
                    ]]]
                ],
                "responses" => [
                    "200" => ["description" => "Logged in successfully"]
                ]
            ]
        ],
        "/auth/register" => [
            "post" => [
                "tags" => ["User Authentication"],
                "summary" => "Register New User Account",
                "requestBody" => [
                    "required" => true,
                    "content" => ["application/json" => ["schema" => [
                        "type" => "object",
                        "required" => ["full_name", "email", "password"],
                        "properties" => [
                            "full_name" => ["type" => "string"],
                            "email" => ["type" => "string"],
                            "password" => ["type" => "string", "minLength" => 6]
                        ]
                    ]]]
                ],
                "responses" => [
                    "201" => ["description" => "Account created successfully"]
                ]
            ]
        ],
        "/auth/logout" => [
            "post" => [
                "tags" => ["User Authentication"],
                "summary" => "Terminate User Session",
                "responses" => [
                    "200" => ["description" => "Logged out successfully"]
                ]
            ]
        ]
    ],
    "components" => [
        "securitySchemes" => [
            "BearerAuth" => [
                "type" => "http",
                "scheme" => "bearer",
                "bearerFormat" => "JWT",
                "description" => "Stateless In-Memory JWT issued by `POST /api/v1/oauth/token`."
            ]
        ],
        "parameters" => [
            "UserEmailHeader" => [
                "name" => "X-Authenticated-User-Email",
                "in" => "header",
                "required" => false,
                "schema" => ["type" => "string", "format" => "email", "example" => "creator@ak23studikit.com"],
                "description" => "Delegated user email identity header."
            ],
            "UserIdHeader" => [
                "name" => "X-Authenticated-User-Id",
                "in" => "header",
                "required" => false,
                "schema" => ["type" => "string", "example" => "user_uuid_here"],
                "description" => "Delegated user ID identity header."
            ]
        ],
        "schemas" => [
            "TokenResponse" => [
                "type" => "object",
                "properties" => [
                    "token_type" => ["type" => "string", "example" => "Bearer"],
                    "access_token" => ["type" => "string", "example" => "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9..."],
                    "expires_in" => ["type" => "integer", "example" => 3600],
                    "client_id" => ["type" => "string", "example" => "ak23_cc_gateway_prod"],
                    "tier" => ["type" => "string", "example" => "enterprise"],
                    "scopes" => [
                        "type" => "array",
                        "items" => ["type" => "string"],
                        "example" => ["products:sync", "orders:sync", "orders:write", "products:write", "bundles:write", "discounts:write", "webhooks:manage"]
                    ]
                ]
            ],
            "UserDashboardResponse" => [
                "type" => "object",
                "properties" => [
                    "status" => ["type" => "string", "example" => "success"],
                    "data" => [
                        "type" => "object",
                        "properties" => [
                            "user" => [
                                "type" => "object",
                                "properties" => [
                                    "id" => ["type" => "string"],
                                    "email" => ["type" => "string"],
                                    "full_name" => ["type" => "string"],
                                    "role" => ["type" => "string"],
                                    "preferred_currency" => ["type" => "string"]
                                ]
                            ],
                            "metrics" => [
                                "type" => "object",
                                "properties" => [
                                    "total_orders" => ["type" => "integer"],
                                    "completed_orders" => ["type" => "integer"],
                                    "total_spent_usd" => ["type" => "number"],
                                    "total_spent_tzs" => ["type" => "number"],
                                    "library_items" => ["type" => "integer"]
                                ]
                            ],
                            "recent_orders" => [
                                "type" => "array",
                                "items" => ["type" => "object"]
                            ]
                        ]
                    ]
                ]
            ],
            "ErrorResponse" => [
                "type" => "object",
                "properties" => [
                    "error" => ["type" => "string"],
                    "message" => ["type" => "string"],
                    "status" => ["type" => "integer"],
                    "timestamp" => ["type" => "string", "format" => "date-time"]
                ]
            ]
        ],
        "responses" => [
            "Unauthorized" => [
                "description" => "Missing or invalid Bearer token",
                "content" => ["application/json" => ["schema" => ["\$ref" => "#/components/schemas/ErrorResponse"]]]
            ],
            "Forbidden" => [
                "description" => "Insufficient token scopes or account tier privileges",
                "content" => ["application/json" => ["schema" => ["\$ref" => "#/components/schemas/ErrorResponse"]]]
            ]
        ]
    ]
];

$json = json_encode($openapi, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

$target1 = __DIR__ . '/../api/v1/docs/openapi.json';
$target2 = __DIR__ . '/../public_html/api/v1/docs/openapi.json';

file_put_contents($target1, $json);
file_put_contents($target2, $json);

echo "OpenAPI JSON successfully generated and written to:\n- $target1\n- $target2\n";
