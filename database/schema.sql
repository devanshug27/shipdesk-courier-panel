-- ShipDesk schema. Tokens {PK} and {ENGINE} are replaced per database driver (MySQL / SQLite).
-- Statements are separated by ";" followed by a newline. Do not use ";" inside strings.

CREATE TABLE IF NOT EXISTS users (
  id {PK},
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role VARCHAR(20) NOT NULL DEFAULT 'ops',
  active INTEGER NOT NULL DEFAULT 1,
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL
) {ENGINE};

CREATE TABLE IF NOT EXISTS settings (
  k VARCHAR(100) NOT NULL PRIMARY KEY,
  v TEXT NULL
) {ENGINE};

CREATE TABLE IF NOT EXISTS warehouses (
  id {PK},
  name VARCHAR(120) NOT NULL,
  contact_name VARCHAR(120) NOT NULL,
  phone VARCHAR(20) NOT NULL,
  email VARCHAR(190) NULL,
  address VARCHAR(500) NOT NULL,
  city VARCHAR(100) NOT NULL,
  state VARCHAR(100) NOT NULL,
  pincode VARCHAR(6) NOT NULL,
  gstin VARCHAR(20) NULL,
  courier_alias VARCHAR(190) NULL,
  is_default INTEGER NOT NULL DEFAULT 0,
  active INTEGER NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL
) {ENGINE};

CREATE TABLE IF NOT EXISTS courier_accounts (
  id {PK},
  code VARCHAR(40) NOT NULL UNIQUE,
  label VARCHAR(120) NOT NULL,
  kind VARCHAR(5) NOT NULL,
  max_weight DECIMAL(8,2) NOT NULL DEFAULT 0,
  enabled INTEGER NOT NULL DEFAULT 1,
  mode VARCHAR(10) NOT NULL DEFAULT 'mock',
  priority INTEGER NOT NULL DEFAULT 10,
  credentials_enc TEXT NULL,
  settings_json TEXT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) {ENGINE};

CREATE TABLE IF NOT EXISTS rate_cards (
  id {PK},
  courier_code VARCHAR(40) NOT NULL,
  zone CHAR(1) NOT NULL,
  first_slab_g INTEGER NOT NULL DEFAULT 500,
  first_price DECIMAL(10,2) NOT NULL DEFAULT 0,
  add_slab_g INTEGER NOT NULL DEFAULT 500,
  add_price DECIMAL(10,2) NOT NULL DEFAULT 0,
  per_kg DECIMAL(10,2) NOT NULL DEFAULT 0,
  min_charge DECIMAL(10,2) NOT NULL DEFAULT 0,
  rto_pct DECIMAL(6,2) NOT NULL DEFAULT 100
) {ENGINE};

CREATE UNIQUE INDEX IF NOT EXISTS ux_rate_cards ON rate_cards (courier_code, zone);

CREATE TABLE IF NOT EXISTS courier_rules (
  id {PK},
  name VARCHAR(150) NOT NULL,
  priority INTEGER NOT NULL DEFAULT 10,
  cond_payment VARCHAR(10) NULL,
  cond_type VARCHAR(5) NULL,
  cond_weight_min DECIMAL(8,2) NULL,
  cond_weight_max DECIMAL(8,2) NULL,
  cond_zone CHAR(1) NULL,
  cond_state VARCHAR(100) NULL,
  cond_value_min DECIMAL(12,2) NULL,
  cond_value_max DECIMAL(12,2) NULL,
  action VARCHAR(10) NOT NULL,
  courier_code VARCHAR(40) NOT NULL,
  enabled INTEGER NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL
) {ENGINE};

CREATE TABLE IF NOT EXISTS serviceability (
  id {PK},
  courier_code VARCHAR(40) NOT NULL,
  pincode VARCHAR(6) NOT NULL,
  cod INTEGER NOT NULL DEFAULT 1,
  prepaid INTEGER NOT NULL DEFAULT 1,
  oda INTEGER NOT NULL DEFAULT 0
) {ENGINE};

CREATE UNIQUE INDEX IF NOT EXISTS ux_serviceability ON serviceability (courier_code, pincode);

CREATE TABLE IF NOT EXISTS pincode_blocks (
  id {PK},
  pincode VARCHAR(6) NOT NULL,
  courier_code VARCHAR(40) NULL,
  reason VARCHAR(255) NULL,
  created_at DATETIME NOT NULL
) {ENGINE};

CREATE TABLE IF NOT EXISTS pincodes (
  pincode VARCHAR(6) NOT NULL PRIMARY KEY,
  city VARCHAR(100) NULL,
  state VARCHAR(100) NULL,
  is_metro INTEGER NOT NULL DEFAULT 0,
  is_special INTEGER NOT NULL DEFAULT 0
) {ENGINE};

CREATE TABLE IF NOT EXISTS orders (
  id {PK},
  order_no VARCHAR(40) NOT NULL UNIQUE,
  type VARCHAR(5) NOT NULL DEFAULT 'b2c',
  payment_mode VARCHAR(10) NOT NULL DEFAULT 'prepaid',
  to_pay INTEGER NOT NULL DEFAULT 0,
  cod_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
  invoice_value DECIMAL(12,2) NOT NULL DEFAULT 0,
  invoice_no VARCHAR(60) NULL,
  ewaybill_no VARCHAR(30) NULL,
  warehouse_id INTEGER NOT NULL,
  consignee_name VARCHAR(150) NOT NULL,
  consignee_company VARCHAR(150) NULL,
  phone VARCHAR(20) NOT NULL,
  alt_phone VARCHAR(20) NULL,
  email VARCHAR(190) NULL,
  gstin VARCHAR(20) NULL,
  address VARCHAR(500) NOT NULL,
  landmark VARCHAR(190) NULL,
  city VARCHAR(100) NOT NULL,
  state VARCHAR(100) NOT NULL,
  pincode VARCHAR(6) NOT NULL,
  dead_weight DECIMAL(10,3) NOT NULL DEFAULT 0,
  remarks VARCHAR(500) NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'new',
  source VARCHAR(10) NOT NULL DEFAULT 'manual',
  created_by INTEGER NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) {ENGINE};

CREATE INDEX IF NOT EXISTS ix_orders_status ON orders (status);
CREATE INDEX IF NOT EXISTS ix_orders_phone ON orders (phone);

CREATE TABLE IF NOT EXISTS order_boxes (
  id {PK},
  order_id INTEGER NOT NULL,
  qty INTEGER NOT NULL DEFAULT 1,
  length DECIMAL(8,2) NOT NULL DEFAULT 0,
  width DECIMAL(8,2) NOT NULL DEFAULT 0,
  height DECIMAL(8,2) NOT NULL DEFAULT 0,
  weight DECIMAL(10,3) NOT NULL DEFAULT 0
) {ENGINE};

CREATE INDEX IF NOT EXISTS ix_boxes_order ON order_boxes (order_id);

CREATE TABLE IF NOT EXISTS order_items (
  id {PK},
  order_id INTEGER NOT NULL,
  name VARCHAR(190) NOT NULL,
  sku VARCHAR(80) NULL,
  hsn VARCHAR(20) NULL,
  qty INTEGER NOT NULL DEFAULT 1,
  price DECIMAL(12,2) NOT NULL DEFAULT 0
) {ENGINE};

CREATE INDEX IF NOT EXISTS ix_items_order ON order_items (order_id);

CREATE TABLE IF NOT EXISTS shipments (
  id {PK},
  order_id INTEGER NOT NULL,
  courier_code VARCHAR(40) NOT NULL,
  awb VARCHAR(60) NOT NULL,
  lr_no VARCHAR(60) NULL,
  status VARCHAR(24) NOT NULL DEFAULT 'booked',
  status_text VARCHAR(255) NULL,
  charged_weight DECIMAL(10,3) NOT NULL DEFAULT 0,
  freight DECIMAL(12,2) NOT NULL DEFAULT 0,
  cod_charge DECIMAL(12,2) NOT NULL DEFAULT 0,
  other_charges DECIMAL(12,2) NOT NULL DEFAULT 0,
  gst DECIMAL(12,2) NOT NULL DEFAULT 0,
  total_charge DECIMAL(12,2) NOT NULL DEFAULT 0,
  rto_charge DECIMAL(12,2) NOT NULL DEFAULT 0,
  rto_charged INTEGER NOT NULL DEFAULT 0,
  quote_json TEXT NULL,
  pickup_date DATE NULL,
  picked_up_at DATETIME NULL,
  expected_delivery DATE NULL,
  delivered_at DATETIME NULL,
  last_event_at DATETIME NULL,
  last_remark VARCHAR(255) NULL,
  attempts INTEGER NOT NULL DEFAULT 0,
  is_rto INTEGER NOT NULL DEFAULT 0,
  cancelled_at DATETIME NULL,
  raw_json TEXT NULL,
  created_by INTEGER NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) {ENGINE};

CREATE INDEX IF NOT EXISTS ix_shipments_status ON shipments (status);
CREATE INDEX IF NOT EXISTS ix_shipments_awb ON shipments (awb);
CREATE INDEX IF NOT EXISTS ix_shipments_order ON shipments (order_id);

CREATE TABLE IF NOT EXISTS tracking_events (
  id {PK},
  shipment_id INTEGER NOT NULL,
  status VARCHAR(24) NOT NULL,
  location VARCHAR(190) NULL,
  remark VARCHAR(255) NULL,
  event_time DATETIME NOT NULL,
  created_at DATETIME NOT NULL
) {ENGINE};

CREATE UNIQUE INDEX IF NOT EXISTS ux_tracking ON tracking_events (shipment_id, event_time, status);

CREATE TABLE IF NOT EXISTS ndr_cases (
  id {PK},
  shipment_id INTEGER NOT NULL,
  attempt_no INTEGER NOT NULL DEFAULT 1,
  reason VARCHAR(255) NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'open',
  action_note VARCHAR(500) NULL,
  new_phone VARCHAR(20) NULL,
  new_address VARCHAR(500) NULL,
  reattempt_date DATE NULL,
  actioned_by INTEGER NULL,
  actioned_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) {ENGINE};

CREATE INDEX IF NOT EXISTS ix_ndr_status ON ndr_cases (status);

CREATE TABLE IF NOT EXISTS wallet_txns (
  id {PK},
  type VARCHAR(10) NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  balance_after DECIMAL(12,2) NOT NULL,
  ref_type VARCHAR(20) NULL,
  ref_id INTEGER NULL,
  remark VARCHAR(255) NULL,
  created_by INTEGER NULL,
  created_at DATETIME NOT NULL
) {ENGINE};

CREATE TABLE IF NOT EXISTS cod_remittances (
  id {PK},
  shipment_id INTEGER NOT NULL,
  cod_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
  deduction DECIMAL(12,2) NOT NULL DEFAULT 0,
  remit_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
  status VARCHAR(12) NOT NULL DEFAULT 'pending',
  utr VARCHAR(60) NULL,
  due_date DATE NULL,
  received_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) {ENGINE};

CREATE INDEX IF NOT EXISTS ix_cod_status ON cod_remittances (status);

CREATE TABLE IF NOT EXISTS weight_disputes (
  id {PK},
  shipment_id INTEGER NOT NULL,
  declared_weight DECIMAL(10,3) NOT NULL DEFAULT 0,
  charged_weight DECIMAL(10,3) NOT NULL DEFAULT 0,
  extra_charge DECIMAL(12,2) NOT NULL DEFAULT 0,
  status VARCHAR(12) NOT NULL DEFAULT 'open',
  note VARCHAR(500) NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) {ENGINE};

CREATE TABLE IF NOT EXISTS audit_log (
  id {PK},
  user_id INTEGER NULL,
  action VARCHAR(60) NOT NULL,
  detail VARCHAR(500) NULL,
  created_at DATETIME NOT NULL
) {ENGINE};

CREATE TABLE IF NOT EXISTS webhook_log (
  id {PK},
  courier_code VARCHAR(40) NOT NULL,
  payload TEXT NULL,
  ip VARCHAR(45) NULL,
  received_at DATETIME NOT NULL
) {ENGINE};
