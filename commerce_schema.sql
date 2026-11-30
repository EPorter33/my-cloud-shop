-- Run once after product_catalog_schema.sql in the app's Azure SQL database.

IF OBJECT_ID(N'dbo.shop_orders', N'U') IS NULL
BEGIN
    CREATE TABLE dbo.shop_orders (
        order_id int IDENTITY(1,1) NOT NULL
            CONSTRAINT PK_shop_orders PRIMARY KEY,
        customer_email nvarchar(320) NOT NULL,
        customer_name nvarchar(255) NOT NULL,
        total_pence bigint NOT NULL,
        payment_method nvarchar(30) NOT NULL,
        payment_status nvarchar(30) NOT NULL
            CONSTRAINT DF_shop_orders_payment_status DEFAULT (N'simulated_approved'),
        order_status nvarchar(20) NOT NULL
            CONSTRAINT DF_shop_orders_status DEFAULT (N'processing'),
        created_at datetime2 NOT NULL
            CONSTRAINT DF_shop_orders_created DEFAULT SYSUTCDATETIME(),
        updated_at datetime2 NOT NULL
            CONSTRAINT DF_shop_orders_updated DEFAULT SYSUTCDATETIME(),
        CONSTRAINT CK_shop_orders_total CHECK (total_pence >= 0),
        CONSTRAINT CK_shop_orders_method CHECK (
            payment_method IN (N'demo_card', N'demo_wallet', N'demo_bank_transfer')
        ),
        CONSTRAINT CK_shop_orders_payment_status CHECK (
            payment_status = N'simulated_approved'
        ),
        CONSTRAINT CK_shop_orders_status CHECK (
            order_status IN (N'processing', N'shipped', N'delivered')
        )
    );

    CREATE INDEX IX_shop_orders_customer
        ON dbo.shop_orders(customer_email, created_at DESC);
END;

IF OBJECT_ID(N'dbo.shop_order_items', N'U') IS NULL
BEGIN
    CREATE TABLE dbo.shop_order_items (
        order_item_id int IDENTITY(1,1) NOT NULL
            CONSTRAINT PK_shop_order_items PRIMARY KEY,
        order_id int NOT NULL,
        product_id int NOT NULL,
        product_name nvarchar(150) NOT NULL,
        quantity int NOT NULL,
        unit_price_pence int NOT NULL,
        item_total_pence bigint NOT NULL,
        CONSTRAINT FK_shop_order_items_order FOREIGN KEY (order_id)
            REFERENCES dbo.shop_orders(order_id) ON DELETE CASCADE,
        CONSTRAINT CK_shop_order_items_quantity CHECK (quantity BETWEEN 1 AND 99),
        CONSTRAINT CK_shop_order_items_price CHECK (unit_price_pence >= 0),
        CONSTRAINT CK_shop_order_items_total CHECK (item_total_pence >= 0)
    );

    CREATE INDEX IX_shop_order_items_order
        ON dbo.shop_order_items(order_id);
END;

IF OBJECT_ID(N'dbo.shop_wishlist', N'U') IS NULL
BEGIN
    CREATE TABLE dbo.shop_wishlist (
        customer_email nvarchar(320) NOT NULL,
        product_id int NOT NULL,
        created_at datetime2 NOT NULL
            CONSTRAINT DF_shop_wishlist_created DEFAULT SYSUTCDATETIME(),
        CONSTRAINT PK_shop_wishlist PRIMARY KEY (customer_email, product_id),
        CONSTRAINT FK_shop_wishlist_product FOREIGN KEY (product_id)
            REFERENCES dbo.shop_products(product_id)
    );
END;
