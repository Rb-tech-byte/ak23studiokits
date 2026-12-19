# AK23 Studio Kits - Complete Developer & API Integration Guide (v1.1)

Welcome to the **AK23 Studio Kits API** developer documentation. This guide is written for software engineers, mobile developers (Flutter, React Native, Swift, Kotlin), frontend architects, and backend/ERP integrators building on top of the AK23 Studio Kits ecosystem.

Every endpoint supports full **CRUD (Create, Read, Update, Delete)** operations, strictly formatted JSON responses, scope-based JWT / OAuth 2.0 asymmetric authentication, and idempotent transactional guarantees.

---

## Table of Contents

1. [Architecture & Base URLs](#1-architecture--base-urls)
2. [Uniform Request & Response Format](#2-uniform-request--response-format)
3. [Authentication & Authorization](#3-authentication--authorization)
   - [A. User Authentication (Mobile & Web Clients)](#a-user-authentication-mobile--web-clients)
   - [B. Machine-to-Machine OAuth 2.0 (External Integrators)](#b-machine-to-machine-oauth-20-external-integrators)
   - [C. Permission Scopes Matrix](#c-permission-scopes-matrix)
4. [Complete RESTful API Reference](#4-complete-restful-api-reference)
   - [1. Authentication & User Profile](#1-authentication--user-profile)
   - [2. Products & Inventory](#2-products--inventory)
   - [3. Categories & Subcategories](#3-categories--subcategories)
   - [4. Bundles & Studio Kits](#4-bundles--studio-kits)
   - [5. Orders & Checkout Engine](#5-orders--checkout-engine)
   - [6. Discounts & Promotional Offers](#6-discounts--promotional-offers)
   - [7. Microphone Audio Test Lab](#7-microphone-audio-test-lab)
   - [8. Customer Reviews & Ratings](#8-customer-reviews--ratings)
   - [9. User Cart, Favorites & Digital Library](#9-user-cart-favorites--digital-library)
   - [10. User Notifications](#10-user-notifications)
   - [11. Affiliate & Referral Program](#11-affiliate--referral-program)
   - [12. Targeted Ads & Social Sharing](#12-targeted-ads--social-sharing)
   - [13. Site Settings & Dynamic CMS](#13-site-settings--dynamic-cms)
   - [14. Payments & Gateways (Selcom & Cash)](#14-payments--gateways-selcom--cash)
   - [15. Webhooks Subscriptions & Event Dispatcher](#15-webhooks-subscriptions--event-dispatcher)
   - [16. High-Performance Bulk Data Sync](#16-high-performance-bulk-data-sync)
5. [Step-by-Step Integration Tutorials](#5-step-by-step-integration-tutorials)
   - [Mobile Integration (Flutter / React Native)](#mobile-integration-flutter--react-native)
   - [External Backend / ERP Integration (Node.js / Python)](#external-backend--erp-integration-nodejs--python)
6. [Webhooks Event Reference & HMAC Verification](#6-webhooks-event-reference--hmac-verification)
7. [Error Handling & Status Codes](#7-error-handling--status-codes)

---

## 1. Architecture & Base URLs

### Base URL Resolution
Depending on your deployment environment, use the appropriate base URL:

- **Local Development (WAMP / Apache Subfolder):**
  ```text
  http://localhost/ak23studikit/api/v1
  ```
- **Local Dev Server (Vite Proxy / Local Host):**
  ```text
  http://localhost:5173/api/v1
  ```
- **Production Server:**
  ```text
  https://ak23studiokits.com/api/v1
  ```

### Standard Headers
All requests sent to the API should include standard HTTP headers:

```http
Content-Type: application/json
Accept: application/json
Authorization: Bearer <ACCESS_TOKEN>
```

---

## 2. Uniform Request & Response Format

### Success Responses (HTTP 200, 201)
All successful endpoints return a uniform JSON wrapper containing `status` and `data` (or entity-specific keys):

```json
{
  "status": "success",
  "data": {
    "id": "prod_a1b2c3d4",
    "name": "Shure SM7B Dynamic Microphone",
    "price": 399.00
  },
  "pagination": {
    "page": 1,
    "limit": 20,
    "total": 45,
    "pages": 3
  }
}
```

### Error Responses (HTTP 400, 401, 403, 404, 409, 429, 500)
Error responses provide a machine-readable `error` code and human-readable `message`:

```json
{
  "status": "error",
  "error": "invalid_credentials",
  "message": "Invalid email or password provided.",
  "status_code": 401,
  "timestamp": "2026-09-24T00:15:00Z"
}
```

---

## 3. Authentication & Authorization

### A. User Authentication (Mobile & Web Clients)

Mobile apps and single-page apps (SPAs) authenticate users via Email/Password or Google Identity Services. Upon successful login, the server returns a signed **JSON Web Token (JWT)** valid for 7 days.

#### 1. Register User
`POST /auth/register`
- **Request Body:**
  ```json
  {
    "full_name": "Jane Doe",
    "email": "jane@example.com",
    "password": "SecurePassword123!"
  }
  ```
- **Response (201 Created):**
  ```json
  {
    "status": "success",
    "data": {
      "access_token": "eyJhbGciOi...",
      "token_type": "Bearer",
      "expires_in": 604800,
      "user": {
        "id": "usr_94f8e32a1",
        "full_name": "Jane Doe",
        "email": "jane@example.com",
        "role": "user",
        "avatar_url": null
      }
    }
  }
  ```

#### 2. User & Admin Login
`POST /auth/login`
- **Request Body:**
  ```json
  {
    "email": "jane@example.com",
    "password": "SecurePassword123!"
  }
  ```
- **Response (200 OK):** Returns the JWT token and user profile.

#### 3. Google OAuth 2.0 Sign-In
`POST /auth/google`
- **Request Body:**
  ```json
  {
    "credential": "<GOOGLE_ID_TOKEN>"
  }
  ```

#### 4. Current User Session Check
`GET /auth/me`
- **Headers:** `Authorization: Bearer <ACCESS_TOKEN>`
- **Response (200 OK):**
  ```json
  {
    "status": "success",
    "data": {
      "is_logged_in": true,
      "auth_type": "jwt",
      "user": {
        "id": "usr_94f8e32a1",
        "full_name": "Jane Doe",
        "email": "jane@example.com",
        "role": "user",
        "avatar_url": "https://..."
      }
    }
  }
  ```

#### 5. Logout
`POST /auth/logout`
- **Response (200 OK):** Clears session cookies and invalidates local authentication.

---

### B. Machine-to-Machine OAuth 2.0 (External Integrators)

Third-party systems (ERPs, inventory systems, partner platforms) authenticate securely using **Asymmetric RSA-SHA256 Cryptography**. No shared secrets are passed in plaintext.

```mermaid
sequenceDiagram
    autonumber
    actor Client as Integrator / Mobile Backend
    participant Auth as AK23 OAuth Server (/oauth/token)
    participant API as AK23 Resource API

    Client->>Client: Generate RSA-SHA256 Signature of (clientId + "|" + timestamp)
    Client->>Auth: POST /oauth/token (X-Client-ID, X-Signature, X-Timestamp)
    Auth->>Auth: Verify Signature with registered Public Key
    Auth-->>Client: Return 1-Hour Access JWT Token + Scopes
    Client->>API: GET/POST /products, /orders (Bearer Token)
    API-->>Client: 200 OK Resource Data
```

#### Token Issuance Request
`POST /oauth/token`

**Headers or Body Parameters:**
- `X-Client-ID` (`string`, required): Your provisioned Client ID (e.g. `client_ak23_live_8f3a9`).
- `X-Signature` (`string`, required): Base64-encoded RSA-SHA256 digital signature of `"{X-Client-ID}|{X-Timestamp}"`.
- `X-Timestamp` (`integer`, required): Current UNIX epoch timestamp in seconds (anti-replay tolerance: 300s).

**Sample Node.js Signature Generator:**
```javascript
const crypto = require('crypto');
const axios = require('axios');
const fs = require('fs');

const clientId = 'client_ak23_live_8f3a9';
const privateKey = fs.readFileSync('private_key.pem', 'utf8');
const timestamp = Math.floor(Date.now() / 1000);

// Sign canonical string: clientId|timestamp
const signer = crypto.createSign('SHA256');
signer.update(`${clientId}|${timestamp}`);
const signature = signer.sign(privateKey, 'base64');

async function getAccessToken() {
  const response = await axios.post('https://ak23studiokits.com/api/v1/oauth/token', null, {
    headers: {
      'X-Client-ID': clientId,
      'X-Signature': signature,
      'X-Timestamp': timestamp.toString(),
      'Content-Type': 'application/json'
    }
  });

  console.log('Access Token:', response.data.access_token);
  return response.data.access_token;
}
```

---

### C. Permission Scopes Matrix

| Scope | Description | Typical Role |
| :--- | :--- | :--- |
| `products:read` | View catalog, search items, inspect stock levels | Public / User / Integrator |
| `products:write` | Create, edit, delete products & adjust stock | Admin / ERP Integrator |
| `orders:read` | Read customer orders & tracking status | User (own) / Admin (all) |
| `orders:write` | Create orders, update statuses, trigger refunds | User / Checkout / Admin |
| `categories:write` | Create, update, or delete categories & subcategories | Admin |
| `bundles:write` | Create, update, or delete Studio Kit bundles | Admin |
| `discounts:read` | Read active coupon codes and promotion rules | User / Integrator |
| `discounts:write` | Create, modify, and delete coupon codes & banners | Admin |
| `reviews:read` | Read submitted reviews and administrative queue | Public / Admin |
| `reviews:write` | Approve, reject, reply to, or delete reviews | User / Admin |
| `webhooks:manage` | Register, update, test, and delete webhook subscriptions | Admin / Integrator |
| `settings:write` | Manage platform configuration and CMS content | Admin |
| `analytics:read` | Access real-time analytics and revenue metrics | Admin |

---

## 4. Complete RESTful API Reference

---

### 1. Authentication & User Profile

#### Endpoints
- `POST /auth/register` — Register a new account.
- `POST /auth/login` — Login with email & password.
- `POST /auth/google` — Sign in with Google ID token.
- `GET /auth/me` — Retrieve active session identity.
- `POST /auth/logout` — Terminate session.
- `PUT /user/profile` — Update user profile (name, phone, avatar, preferences).
- `POST /user/settings/password` — Change password.
- `DELETE /user/account` — Delete account and data.

#### Profile Update Example
`PUT /user/profile`
```json
{
  "full_name": "Jane Doe",
  "phone": "+255 700 000 000",
  "preferred_language": "en",
  "preferred_currency": "USD"
}
```

---

### 2. Products & Inventory

#### Endpoints
- `GET /products` — List products with filters & pagination.
- `GET /products/{id}` — Get detailed product info (with specs, images, stock).
- `GET /products/search?q={query}` — Search product titles and descriptions.
- `POST /products` — **[C]** Create new product (Auth required).
- `PUT /products/{id}` — **[U]** Update full product details (Auth required).
- `PATCH /products/{id}` — **[U]** Partially update product (Auth required).
- `POST /inventory/adjust` — **[U]** Increment or decrement stock level (Auth required).
- `DELETE /products/{id}` — **[D]** Delete product (Auth required).

#### Query Parameters for `GET /products`
| Parameter | Type | Description |
| :--- | :--- | :--- |
| `category` | `string` | Filter by category slug or ID (e.g. `microphones`). |
| `subcategory` | `string` | Filter by subcategory slug or ID (e.g. `usb-mics`). |
| `brand` | `string` | Filter by brand name (e.g. `Shure`, `Rode`). |
| `min_price` | `number` | Minimum price threshold. |
| `max_price` | `number` | Maximum price threshold. |
| `in_stock` | `boolean` | `true` to return only available items. |
| `sort` | `string` | `price_asc`, `price_desc`, `newest`, `popular`. |
| `page` | `integer` | Page number (default: `1`). |
| `limit` | `integer` | Items per page (default: `20`, max: `100`). |

#### Create Product Example
`POST /products`
```json
{
  "name": "Audio-Technica AT2020",
  "slug": "audio-technica-at2020",
  "category_id": 1,
  "subcategory_id": 3,
  "brand": "Audio-Technica",
  "price": 99.00,
  "original_price": 149.00,
  "stock_quantity": 25,
  "short_description": "Cardioid Condenser Microphone ideal for project/home-studio applications.",
  "description": "<p>Full studio grade microphone description...</p>",
  "images": [
    "https://ak23studiokits.com/uploads/at2020-front.png",
    "https://ak23studiokits.com/uploads/at2020-angle.png"
  ],
  "specs": {
    "polar_pattern": "Cardioid",
    "frequency_response": "20Hz - 20kHz",
    "connectivity": "XLR"
  },
  "is_featured": 1,
  "is_active": 1
}
```

#### Adjust Inventory Stock Example
`POST /inventory/adjust`
```json
{
  "product_id": "prod_12345",
  "adjustment": -2,
  "reason": "Order fulfillment #ord_98765"
}
```

---

### 3. Categories & Subcategories

#### Endpoints
- `GET /categories` — List all active categories with nested subcategories.
- `GET /categories/{id}` — Get single category details.
- `POST /categories` — **[C]** Create new category (`categories:write`).
- `PUT /categories/{id}` — **[U]** Update category (`categories:write`).
- `DELETE /categories/{id}` — **[D]** Delete category (`categories:write`).
- `GET /subcategories` — List all subcategories.
- `POST /subcategories` — **[C]** Create subcategory (`categories:write`).
- `PUT /subcategories/{id}` — **[U]** Update subcategory (`categories:write`).
- `DELETE /subcategories/{id}` — **[D]** Delete subcategory (`categories:write`).

#### Create Category Example
`POST /categories`
```json
{
  "name": "Studio Monitors",
  "slug": "studio-monitors",
  "description": "High-fidelity active nearfield studio speakers.",
  "image_url": "https://ak23studiokits.com/uploads/monitors.png",
  "display_order": 2,
  "is_active": 1
}
```

---

### 4. Bundles & Studio Kits

Bundles allow combining multiple hardware items into a single discounted package.

#### Endpoints
- `GET /bundles` — List all bundles with pricing, savings, and products.
- `GET /bundles/{id}` — Get single bundle with nested product details.
- `POST /bundles` — **[C]** Create new bundle (`bundles:write`).
- `PUT /bundles/{id}` — **[U]** Update bundle details (`bundles:write`).
- `DELETE /bundles/{id}` — **[D]** Delete bundle (`bundles:write`).

#### Create Bundle Example
`POST /bundles`
```json
{
  "name": "Ultimate Podcaster Studio Kit",
  "slug": "ultimate-podcaster-studio-kit",
  "description": "Everything you need to launch a broadcast-quality podcast.",
  "price": 499.00,
  "original_price": 649.00,
  "image_url": "https://ak23studiokits.com/uploads/podcast-bundle.png",
  "product_ids": [101, 104, 112],
  "is_active": 1
}
```

---

### 5. Orders & Checkout Engine

#### Endpoints
- `GET /orders` — List orders with filters (`orders:read`).
- `GET /orders/{id}` — Retrieve order detail with line items & payment history.
- `POST /orders` or `POST /orders/checkout` — **[C]** Create & process order.
- `GET /orders/{id}/invoice` — Generate order invoice (HTML/JSON).
- `PATCH /orders/{id}/status` — **[U]** Update status (`pending`, `processing`, `shipped`, `delivered`, `cancelled`).
- `DELETE /orders/{id}` — **[D]** Cancel order (`orders:write`).

#### Create Order / Checkout Example
`POST /orders/checkout`
```json
{
  "customer": {
    "full_name": "Alex Johnson",
    "email": "alex@example.com",
    "phone": "+255 712 345 678"
  },
  "shipping_address": {
    "address_line1": "Plot 45, Ali Hassan Mwinyi Rd",
    "city": "Dar es Salaam",
    "state": "Dar es Salaam",
    "postal_code": "14111",
    "country": "Tanzania"
  },
  "items": [
    { "product_id": "prod_001", "quantity": 1, "price": 399.00 },
    { "product_id": "prod_004", "quantity": 2, "price": 49.00 }
  ],
  "coupon_code": "STUDIO20",
  "payment_method": "selcom",
  "notes": "Please call before delivery"
}
```

---

### 6. Discounts & Promotional Offers

#### Endpoints
- `GET /discounts` — List all discount / coupon codes (`discounts:read`).
- `GET /discounts/{id}` — Get single discount coupon.
- `POST /discounts` — **[C]** Create coupon code (`discounts:write`).
- `PATCH /discounts/{id}` — **[U]** Update coupon code (`discounts:write`).
- `DELETE /discounts/{id}` — **[D]** Delete coupon code (`discounts:write`).
- `POST /orders/validate-coupon` — Validate coupon before checkout.
- `GET /offers` — List public promotional banners & special offers.
- `GET /offers/{id}` — Get single promotional offer.
- `POST /offers` — **[C]** Create promotional offer banner (`discounts:write`).
- `PUT /offers/{id}` — **[U]** Update promotional offer banner (`discounts:write`).
- `DELETE /offers/{id}` — **[D]** Delete promotional offer banner (`discounts:write`).

#### Create Coupon Example
`POST /discounts`
```json
{
  "code": "SUMMER50",
  "discount_type": "percentage",
  "discount_value": 15.00,
  "min_order_amount": 100.00,
  "max_uses": 500,
  "expires_at": "2026-12-31 23:59:59",
  "is_active": 1
}
```

---

### 7. Microphone Audio Test Lab

AK23 features an interactive real-time audio test engine allowing users to hear studio microphones in raw voice, background noise, and instrument scenarios with waveform data.

#### Endpoints
- `GET /mic-test/all` — List all microphones with verified audio samples (supports pagination).
- `GET /mic-test/mics/{id}` — Get microphone with its full audio test playlist.
- `GET /mic-test/stats` — Audio testing engine statistics.
- `GET /mic-test/compare?ids=1,2,3` — Compare 2 to 4 microphones side-by-side.
- `GET /mic-test/brands` — List distinct microphone brands.
- `GET /mic-test/types` — List microphone transducer types (Dynamic, Condenser, Ribbon).
- `GET /mic-test/test-types` — List test scenarios (`spoken_word`, `acoustic_guitar`, `noise_rejection`).
- `POST /mic-test/toggle-status` — Enable/disable microphone in the audio lab.
- `POST /mic-test/audio` — **[C]** Upload & link audio test sample (`products:write`).
- `PUT /mic-test/audio/{id}` — **[U]** Update audio test sample (`products:write`).
- `DELETE /mic-test/audio/{id}` — **[D]** Delete audio test sample (`products:write`).

#### Create Audio Test Example
`POST /mic-test/audio`
```json
{
  "microphone_id": 14,
  "test_type": "spoken_word",
  "title": "Raw Vocal Test (Uncompressed)",
  "audio_url": "https://ak23studiokits.com/uploads/audio/sm7b-spoken.mp3",
  "waveform_json": [0.12, 0.45, 0.89, 0.32, 0.76, 0.22, 0.05],
  "duration_seconds": 34,
  "distance_cm": 15,
  "gain_level_db": 48.0,
  "is_active": 1
}
```

---

### 8. Customer Reviews & Ratings

Comprehensive Alibaba-style customer reviews with attribute-based rating breakdowns (Quality, Durability, Sound Fidelity, Value).

#### Endpoints
- `GET /reviews?product_id={id}` — List verified customer reviews with photos/videos.
- `GET /reviews/attributes?product_id={id}` — Attribute ratings overview & star distribution.
- `GET /reviews/{id}` — Get single review.
- `POST /reviews` — **[C]** Submit product review (with attribute scores & media).
- `POST /reviews/vote` — Upvote or downvote review helpfulness.
- `POST /reviews/{id}/media` — Upload review photos or sound recordings.
- `GET /reviews/admin` — Admin moderation queue (`reviews:read`).
- `PATCH /reviews/{id}/status` — **[U]** Approve (`approved`) or reject review (`reviews:write`).
- `POST /reviews/{id}/reply` — **[C]** Official store response to review (`reviews:write`).
- `DELETE /reviews/{id}` — **[D]** Delete review (`reviews:write`).

#### Submit Review Example
`POST /reviews`
```json
{
  "product_id": 12,
  "order_id": "ord_91823",
  "reviewer_name": "David M.",
  "rating": 5,
  "title": "Crystal clear highs and solid low end",
  "comment": "Used this for a 3-hour vocal session. Zero clipping and clean noise floor.",
  "attributes": {
    "sound_quality": 5,
    "build_durability": 4,
    "value_for_money": 5
  },
  "media_urls": [
    "https://ak23studiokits.com/uploads/reviews/rev1.jpg"
  ]
}
```

---

### 9. User Cart, Favorites & Digital Library

#### Cart Endpoints (Server-side Synchronization)
- `GET /user/cart` — Get active user cart.
- `POST /user/cart` — Add item to cart (`product_id`, `quantity`).
- `PUT /user/cart/{productId}` — Update quantity.
- `DELETE /user/cart/{productId}` — Remove item.
- `DELETE /user/cart` — Clear entire cart.

#### Wishlist / Favorites Endpoints
- `GET /user/favorites` — List favorite products.
- `POST /user/favorites/toggle` — Toggle favorite (`product_id`).
- `DELETE /user/favorites/{productId}` — Remove favorite.

#### Digital Library Endpoints
- `GET /user/library` — Access purchased digital sound packs, presets, and guides.
- `PATCH /user/library/{id}/download` — Log download and retrieve signed secure download URL.

---

### 10. User Notifications

#### Endpoints
- `GET /user/notifications` — List in-app notifications with unread count.
- `PATCH /user/notifications/{id}/read` — Mark notification as read.
- `DELETE /user/notifications/{id}` — Dismiss notification.

---

### 11. Affiliate & Referral Program

#### Endpoints
- `GET /affiliate` — Get affiliate dashboard (referral link, earnings, conversion rate).
- `POST /affiliate` — Apply / Activate affiliate account.
- `PATCH /affiliate` — Update payout preferences (Bank details, Mobile Money).
- `POST /affiliate/payout` — Request earnings withdrawal.
- `POST /ecosystem/affiliate/register-click` — Register referral click from viral link.

---

### 12. Targeted Ads & Social Sharing

#### Endpoints
- `GET /ecosystem/ads/campaigns` — Fetch active banner campaigns.
- `GET /ads/campaigns/{id}` — Get campaign details.
- `POST /ads/campaigns` — **[C]** Create ad campaign (`ads:write`).
- `PUT /ads/campaigns/{id}` — **[U]** Update ad campaign (`ads:write`).
- `DELETE /ads/campaigns/{id}` — **[D]** Delete ad campaign (`ads:write`).
- `POST /ads/track` — Track ad impression or click (`campaign_id`, `type`: `impression` | `click`).
- `GET /share/{token}` — Resolve viral share link and retrieve attached metadata.
- `POST /ecosystem/share/track` — Track viral sharing actions (WhatsApp, Telegram, X).

---

### 13. Site Settings & Dynamic CMS

#### Endpoints
- `GET /site/settings` or `GET /settings` — Global site metadata, contact info, social links, currency config.
- `PUT /site/settings` — Update site settings (`settings:write`).
- `GET /site/content` — Fetch dynamic CMS pages (About, Terms, Privacy, FAQ).
- `PUT /site/content` — Update CMS pages (`settings:write`).
- `POST /analytics/track` — Track pageviews and client events.
- `GET /analytics/stats` — Retrieve visitor and sales statistics (`analytics:read`).

---

### 14. Payments & Gateways (Selcom & Cash)

#### Endpoints
- `POST /payments/selcom/checkout` — Initiate Selcom online card/mobile money gateway.
- `POST /payments/selcom/push` — Trigger USSD Push prompt to customer's mobile phone (M-Pesa, Airtel Money, Tigo Pesa, Halopesa).
- `GET /payments/selcom/query/{orderId}` — Query live transaction status.
- `POST /payments/cash` — Record Cash on Delivery payment.

#### Selcom USSD Push Request Example
`POST /payments/selcom/push`
```json
{
  "order_id": "ord_812739",
  "phone": "255712345678",
  "amount": 350000,
  "currency": "TZS"
}
```

---

### 15. Webhooks Subscriptions & Event Dispatcher

Integrators can register webhook URLs to receive instant HTTP POST callbacks when events occur.

#### Endpoints
- `GET /webhooks` — List active webhook subscriptions (`webhooks:manage`).
- `POST /webhooks/subscribe` — Register webhook endpoint (`webhooks:manage`).
- `PUT /webhooks/{id}` — Update webhook URL, events, or secret (`webhooks:manage`).
- `DELETE /webhooks/{id}` — Delete webhook subscription (`webhooks:manage`).
- `POST /webhooks/dispatch-test` — Trigger a test event payload (`webhooks:manage`).

#### Webhook Subscribe Example
`POST /webhooks/subscribe`
```json
{
  "target_url": "https://erp.mycompany.com/ak23/webhook",
  "secret": "whsec_9f8a7b6c5d4e3f2a1",
  "events": [
    "order.created",
    "order.paid",
    "inventory.low_stock",
    "review.submitted"
  ]
}
```

---

### 16. High-Performance Bulk Data Sync

Designed for caching engines and offline mobile database synchronization. Supports differential incremental updates via `since` timestamps.

#### Endpoints
- `GET /sync/products?since=1727100000` — Retrieve all product changes since timestamp (`products:sync`).
- `GET /sync/orders?since=1727100000` — Retrieve order updates (`orders:sync`).
- `GET /sync/bundles?since=1727100000` — Retrieve bundle updates (`products:sync`).

---

## 5. Step-by-Step Integration Tutorials

### Mobile Integration (Flutter / React Native)

#### 1. Setup API Service Client
Create a singleton API manager that handles token injection and refresh.

```typescript
// services/ak23Api.ts
import axios from 'axios';
import AsyncStorage from '@react-native-async-storage/async-storage';

const API_BASE_URL = 'https://ak23studiokits.com/api/v1';

const apiClient = axios.create({
  baseURL: API_BASE_URL,
  timeout: 15000,
  headers: {
    'Content-Type': 'application/json',
    'Accept': 'application/json',
  },
});

// Automatic JWT Token Injection Interceptor
apiClient.interceptors.request.use(async (config) => {
  const token = await AsyncStorage.getItem('ak23_access_token');
  if (token) {
    config.headers.Authorization = `Bearer ${token}`;
  }
  return config;
});

export const ak23Api = {
  // Auth
  login: async (email, password) => {
    const res = await apiClient.post('/auth/login', { email, password });
    if (res.data.data.access_token) {
      await AsyncStorage.setItem('ak23_access_token', res.data.data.access_token);
    }
    return res.data.data;
  },

  // Catalog
  getProducts: async (params) => {
    const res = await apiClient.get('/products', { params });
    return res.data;
  },

  // Audio Testing Lab
  getMicTests: async (page = 1) => {
    const res = await apiClient.get('/mic-test/all', { params: { page, limit: 10 } });
    return res.data;
  },

  // Checkout
  createOrder: async (orderPayload) => {
    const res = await apiClient.post('/orders/checkout', orderPayload);
    return res.data;
  }
};
```

---

### External Backend / ERP Integration (Node.js / Python)

#### Python Complete Sync Worker
```python
import time
import base64
import requests
from cryptography.hazmat.primitives import hashes
from cryptography.hazmat.primitives.asymmetric import padding
from cryptography.hazmat.primitives.serialization import load_pem_private_key

BASE_URL = "https://ak23studiokits.com/api/v1"
CLIENT_ID = "client_ak23_live_8f3a9"

# Load RSA Private Key
with open("private_key.pem", "rb") as key_file:
    private_key = load_pem_private_key(key_file.read(), password=None)

def get_access_token():
    timestamp = int(time.time())
    payload = f"{CLIENT_ID}|{timestamp}".encode('utf-8')
    
    # Generate RSA-SHA256 signature
    signature = private_key.sign(
        payload,
        padding.PKCS1v15(),
        hashes.SHA256()
    )
    sig_b64 = base64.b64encode(signature).decode('utf-8')

    headers = {
        "X-Client-ID": CLIENT_ID,
        "X-Signature": sig_b64,
        "X-Timestamp": str(timestamp),
        "Content-Type": "application/json"
    }

    res = requests.post(f"{BASE_URL}/oauth/token", headers=headers)
    res.raise_for_status()
    return res.json()["access_token"]

def sync_products_to_erp():
    token = get_access_token()
    headers = {"Authorization": f"Bearer {token}"}
    
    # Differential sync from last hour
    since_timestamp = int(time.time()) - 3600
    res = requests.get(f"{BASE_URL}/sync/products?since={since_timestamp}", headers=headers)
    
    changes = res.json().get("data", [])
    print(f"Synced {len(changes)} updated products to local ERP.")

if __name__ == "__main__":
    sync_products_to_erp()
```

---

## 6. Webhooks Event Reference & HMAC Verification

When AK23 triggers a webhook callback, it signs the JSON payload with your subscription secret using **HMAC-SHA256** and sends the digest in the `X-AK23-Signature` header.

### Verifying Inbound Webhooks (Node.js Express Example)
```javascript
const express = require('express');
const crypto = require('crypto');

const app = express();
const WEBHOOK_SECRET = 'whsec_9f8a7b6c5d4e3f2a1';

app.post('/webhook', express.raw({ type: 'application/json' }), (req, res) => {
  const signature = req.headers['x-ak23-signature'];
  const hmac = crypto.createHmac('sha256', WEBHOOK_SECRET);
  hmac.update(req.body);
  const calculatedSignature = hmac.digest('hex');

  if (signature !== calculatedSignature) {
    return res.status(401).send('Invalid signature');
  }

  const event = JSON.parse(req.body.toString());
  console.log(`Received event: ${event.event}`, event.data);

  if (event.event === 'order.paid') {
    // Process order fulfillment
  }

  res.status(200).json({ received: true });
});
```

---

## 7. Error Handling & Status Codes

| HTTP Status Code | Meaning | Resolution |
| :--- | :--- | :--- |
| **`200 OK`** | Request succeeded. | Standard successful response. |
| **`201 Created`** | Resource created successfully. | Returned upon successful `POST` operations. |
| **`400 Bad Request`** | Missing or malformed parameters. | Inspect `message` field for missing body parameters. |
| **`401 Unauthorized`** | Missing, expired, or invalid JWT / Signature. | Re-authenticate or renew OAuth token. |
| **`403 Forbidden`** | Token lacks required permission scope. | Check scope requirements in the scope matrix. |
| **`404 Not Found`** | Resource ID does not exist. | Verify resource ID in URL path. |
| **`409 Conflict`** | Resource collision (e.g. duplicate email/slug). | Use unique identifiers or slugs. |
| **`429 Too Many Requests`** | Rate limit exceeded. | Slow down requests (limit: 5,000 req/min for authenticated clients). |
| **`500 Internal Error`** | Server exception. | Check error logs or contact API support. |

---

*Documentation maintained by AK23 Studio Kits Engineering Team. Last updated: September 2026.*
