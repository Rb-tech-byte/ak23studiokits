#!/bin/bash

# ============================================================================
# SonicMarket Database Setup Script
# Automated installation and configuration
# ============================================================================

set -e  # Exit on error

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
NC='\033[0m' # No Color

# Configuration
DB_NAME="sonicmarket"
DB_USER="sonicmarket_user"
DB_PASSWORD=""
POSTGRES_USER="postgres"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

# Functions
print_info() {
    echo -e "${GREEN}[INFO]${NC} $1"
}

print_warn() {
    echo -e "${YELLOW}[WARN]${NC} $1"
}

print_error() {
    echo -e "${RED}[ERROR]${NC} $1"
}

print_header() {
    echo ""
    echo "=================================================="
    echo "$1"
    echo "=================================================="
    echo ""
}

check_prerequisites() {
    print_header "Checking Prerequisites"
    
    # Check if PostgreSQL is installed
    if ! command -v psql &> /dev/null; then
        print_error "PostgreSQL is not installed. Please install PostgreSQL 14+ first."
        exit 1
    fi
    
    # Check PostgreSQL version
    PG_VERSION=$(psql --version | awk '{print $3}' | cut -d. -f1)
    if [ "$PG_VERSION" -lt 14 ]; then
        print_warn "PostgreSQL version $PG_VERSION detected. Version 14+ recommended."
    else
        print_info "PostgreSQL version $PG_VERSION detected ✓"
    fi
    
    # Check if required files exist
    local files=("schema.sql" "seed-data.sql" "api-examples.sql")
    for file in "${files[@]}"; do
        if [ ! -f "$SCRIPT_DIR/$file" ]; then
            print_error "Required file not found: $file"
            exit 1
        fi
    done
    print_info "All required files found ✓"
}

prompt_config() {
    print_header "Configuration"
    
    read -p "Database name (default: sonicmarket): " input_db_name
    DB_NAME=${input_db_name:-$DB_NAME}
    
    read -p "Database user (default: sonicmarket_user): " input_db_user
    DB_USER=${input_db_user:-$DB_USER}
    
    while [ -z "$DB_PASSWORD" ]; do
        read -sp "Database password: " DB_PASSWORD
        echo ""
        if [ -z "$DB_PASSWORD" ]; then
            print_error "Password cannot be empty"
        fi
    done
    
    echo ""
    print_info "Configuration:"
    echo "  Database: $DB_NAME"
    echo "  User: $DB_USER"
    echo ""
}

create_database() {
    print_header "Creating Database"
    
    print_info "Creating database and user..."
    
    # Create database and user
    sudo -u $POSTGRES_USER psql << EOF
-- Check if database exists
SELECT 'CREATE DATABASE $DB_NAME'
WHERE NOT EXISTS (SELECT FROM pg_database WHERE datname = '$DB_NAME')\gexec

-- Check if user exists
DO \$\$
BEGIN
    IF NOT EXISTS (SELECT FROM pg_user WHERE usename = '$DB_USER') THEN
        CREATE USER $DB_USER WITH ENCRYPTED PASSWORD '$DB_PASSWORD';
    END IF;
END
\$\$;

-- Grant privileges
GRANT ALL PRIVILEGES ON DATABASE $DB_NAME TO $DB_USER;
EOF
    
    print_info "Database created ✓"
    
    # Enable extensions
    print_info "Enabling extensions..."
    sudo -u $POSTGRES_USER psql -d $DB_NAME << EOF
CREATE EXTENSION IF NOT EXISTS "uuid-ossp";
CREATE EXTENSION IF NOT EXISTS "pg_trgm";
CREATE EXTENSION IF NOT EXISTS "pg_stat_statements";

GRANT ALL ON SCHEMA public TO $DB_USER;
EOF
    
    print_info "Extensions enabled ✓"
}

run_schema() {
    print_header "Creating Schema"
    
    print_info "Running schema.sql..."
    PGPASSWORD=$DB_PASSWORD psql -U $DB_USER -d $DB_NAME -f "$SCRIPT_DIR/schema.sql" > /dev/null
    
    if [ $? -eq 0 ]; then
        print_info "Schema created successfully ✓"
    else
        print_error "Failed to create schema"
        exit 1
    fi
    
    # Count tables
    TABLE_COUNT=$(PGPASSWORD=$DB_PASSWORD psql -U $DB_USER -d $DB_NAME -t -c "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = 'public' AND table_type = 'BASE TABLE';")
    print_info "Created $TABLE_COUNT tables"
}

load_demo_data() {
    print_header "Loading Demo Data"
    
    read -p "Load demo data? (y/n, default: y): " load_demo
    load_demo=${load_demo:-y}
    
    if [[ $load_demo =~ ^[Yy]$ ]]; then
        print_info "Running seed-data.sql..."
        PGPASSWORD=$DB_PASSWORD psql -U $DB_USER -d $DB_NAME -f "$SCRIPT_DIR/seed-data.sql" > /dev/null
        
        if [ $? -eq 0 ]; then
            print_info "Demo data loaded successfully ✓"
            
            # Show data counts
            print_info "Data summary:"
            PGPASSWORD=$DB_PASSWORD psql -U $DB_USER -d $DB_NAME -t << EOF
SELECT 
    RPAD(table_name, 20) || ': ' || count || ' records'
FROM (
    SELECT 'Users' as table_name, COUNT(*)::text as count FROM users
    UNION ALL SELECT 'Creators', COUNT(*)::text FROM creators
    UNION ALL SELECT 'Products', COUNT(*)::text FROM products
    UNION ALL SELECT 'Categories', COUNT(*)::text FROM categories
    UNION ALL SELECT 'Subcategories', COUNT(*)::text FROM subcategories
    UNION ALL SELECT 'Orders', COUNT(*)::text FROM orders
    UNION ALL SELECT 'Reviews', COUNT(*)::text FROM reviews
) counts
ORDER BY table_name;
EOF
        else
            print_error "Failed to load demo data"
            exit 1
        fi
    else
        print_info "Skipping demo data"
    fi
}

load_api_functions() {
    print_header "Loading API Functions"
    
    print_info "Running api-examples.sql..."
    PGPASSWORD=$DB_PASSWORD psql -U $DB_USER -d $DB_NAME -f "$SCRIPT_DIR/api-examples.sql" > /dev/null
    
    if [ $? -eq 0 ]; then
        print_info "API functions loaded successfully ✓"
        
        # Count functions
        FUNC_COUNT=$(PGPASSWORD=$DB_PASSWORD psql -U $DB_USER -d $DB_NAME -t -c "SELECT COUNT(*) FROM pg_proc WHERE proname LIKE 'get_%' OR proname LIKE 'add_%' OR proname LIKE 'create_%';")
        print_info "Created $FUNC_COUNT API functions"
    else
        print_error "Failed to load API functions"
        exit 1
    fi
}

configure_backup() {
    print_header "Backup Configuration"
    
    read -p "Configure automated backups? (y/n, default: n): " setup_backup
    
    if [[ $setup_backup =~ ^[Yy]$ ]]; then
        BACKUP_DIR="/var/backups/postgresql"
        
        # Create backup directory
        sudo mkdir -p $BACKUP_DIR
        sudo chown $USER:$USER $BACKUP_DIR
        
        # Create backup script
        cat > /tmp/backup-sonicmarket.sh << 'BACKUP_SCRIPT'
#!/bin/bash
DB_NAME="sonicmarket"
DB_USER="sonicmarket_user"
BACKUP_DIR="/var/backups/postgresql"
DATE=$(date +%Y%m%d_%H%M%S)
RETENTION_DAYS=30

mkdir -p $BACKUP_DIR
pg_dump -U $DB_USER -Fc $DB_NAME > $BACKUP_DIR/sonicmarket_$DATE.dump
find $BACKUP_DIR -name "*.dump" -mtime +7 -exec gzip {} \;
find $BACKUP_DIR -name "*.gz" -mtime +$RETENTION_DAYS -delete
echo "Backup completed: sonicmarket_$DATE.dump"
BACKUP_SCRIPT
        
        sudo mv /tmp/backup-sonicmarket.sh /usr/local/bin/backup-sonicmarket.sh
        sudo chmod +x /usr/local/bin/backup-sonicmarket.sh
        
        print_info "Backup script created at /usr/local/bin/backup-sonicmarket.sh"
        print_info "To schedule daily backups, add to crontab:"
        echo "  0 2 * * * /usr/local/bin/backup-sonicmarket.sh >> /var/log/sonicmarket-backup.log 2>&1"
    else
        print_info "Skipping backup configuration"
    fi
}

create_env_file() {
    print_header "Creating Environment File"
    
    ENV_FILE="$SCRIPT_DIR/.env.example"
    
    cat > $ENV_FILE << EOF
# Database Configuration
DATABASE_URL=postgresql://$DB_USER:$DB_PASSWORD@localhost:5432/$DB_NAME
DATABASE_POOL_MIN=2
DATABASE_POOL_MAX=10
DATABASE_POOL_IDLE_TIMEOUT=30000

# Redis Cache (optional)
REDIS_URL=redis://localhost:6379/0
CACHE_TTL_PRODUCTS=300
CACHE_TTL_CATEGORIES=3600

# Performance
ENABLE_QUERY_CACHE=true
QUERY_TIMEOUT=30000
EOF
    
    print_info "Environment template created: .env.example"
    print_warn "Copy .env.example to .env and update as needed"
}

verify_installation() {
    print_header "Verifying Installation"
    
    print_info "Running verification tests..."
    
    # Test database connection
    if PGPASSWORD=$DB_PASSWORD psql -U $DB_USER -d $DB_NAME -c "SELECT 1;" > /dev/null 2>&1; then
        print_info "✓ Database connection successful"
    else
        print_error "✗ Database connection failed"
        exit 1
    fi
    
    # Test API function
    if PGPASSWORD=$DB_PASSWORD psql -U $DB_USER -d $DB_NAME -c "SELECT get_categories();" > /dev/null 2>&1; then
        print_info "✓ API functions working"
    else
        print_warn "⚠ API functions may not be loaded correctly"
    fi
    
    # Check indexes
    INDEX_COUNT=$(PGPASSWORD=$DB_PASSWORD psql -U $DB_USER -d $DB_NAME -t -c "SELECT COUNT(*) FROM pg_indexes WHERE schemaname = 'public';")
    print_info "✓ $INDEX_COUNT indexes created"
}

print_summary() {
    print_header "Installation Complete!"
    
    echo "Database Details:"
    echo "  Host: localhost"
    echo "  Port: 5432"
    echo "  Database: $DB_NAME"
    echo "  User: $DB_USER"
    echo ""
    echo "Connection String:"
    echo "  postgresql://$DB_USER:****@localhost:5432/$DB_NAME"
    echo ""
    echo "Next Steps:"
    echo "  1. Copy .env.example to .env in your application"
    echo "  2. Update DATABASE_URL in .env"
    echo "  3. Install Redis for caching (optional)"
    echo "  4. Configure connection pooling with PgBouncer (for production)"
    echo "  5. Set up monitoring with pg_stat_statements"
    echo ""
    echo "Documentation:"
    echo "  - Database schema: schema.sql"
    echo "  - API functions: api-examples.sql"
    echo "  - Deployment guide: DEPLOYMENT.md"
    echo "  - Full documentation: README.md"
    echo ""
    print_info "Happy coding! 🚀"
}

# Main execution
main() {
    clear
    print_header "SonicMarket Database Setup"
    
    check_prerequisites
    prompt_config
    create_database
    run_schema
    load_demo_data
    load_api_functions
    configure_backup
    create_env_file
    verify_installation
    print_summary
}

# Run main function
main
