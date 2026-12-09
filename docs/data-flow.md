# System Data Flow & Logic Processes (Daloy ng Datos)

Ang dokumentong ito ay nagpapaliwanag sa sunod-sunod na daloy ng impormasyon (logic workflow) sa buong Inventory System. Gumagamit ito ng visual Mermaid diagrams at simpleng Taglish para madaling masundan ng mga nagsisimula pa lamang mag-aral ng web development.

---

## 1. Pangkalahatang Request Lifecycle (Web & API Flow)

Paano naglalakbay ang isang request mula sa browser ng user hanggang sa makabalik ang sagot:

```mermaid
sequenceDiagram
    autonumber
    actor User as User (Browser)
    participant Route as routes/web.php
    participant FormReq as Form Request (Validation)
    participant Controller as Controller (Business Logic)
    participant DB as Firebase Firestore REST
    participant View as Blade Template / JSON

    User->>Route: Nag-submit ng form o nag-click ng link (HTTP GET/POST/PUT/DELETE)
    Route->>FormReq: I-check kung valid ang inputs (hal. unique SKU, valid email)
    alt Validation Failed (May Mali sa Input)
        FormReq-->>User: Ibalik agad sa form na may red error alert banners
    else Validation Passed (Lahat Tama)
        FormReq->>Controller: Ipasa ang malinis at ligtas na validated data
        Controller->>DB: Magbasa o mag-save sa Firestore gamit ang server-side service account
        DB-->>Controller: Matagumpay na naitala ang record
        Controller-->>View: I-render ang updated view kasama ang success flash message
        View-->>User: Makikita ng user ang bagong data at auto-hiding toast alert!
    end
```

---

## 2. Stock In Flow (Papasok na Stock mula sa Supplier)

Kapag may dumating na bagong delivery o package mula sa supplier:

```mermaid
flowchart TD
    Start([User nag-submit ng Stock In form]) --> SkuCheck{Umiiral ba ang SKU?}
    SkuCheck -- Wala / Invalid --> Error404[I-abort: 404 Product Not Found]
    SkuCheck -- Mayroon --> ValQty{Positive number ba ang quantity?}
    ValQty -- Hindi (<= 0) --> ValError[Ibalik na may validation error]
    ValQty -- Oo (> 0) --> TxStart[Simulan ang Firestore atomic commit]

    TxStart --> Incr[Dagdagan ang Product quantity sa Firestore]
    Incr --> CreateLog[Gumawa ng stock_movements record type='in']
    CreateLog --> CreateNotification[Gumawa ng notification record sa Firestore]
    CreateNotification --> Commit[I-commit ang product update, movement, at notification nang sabay]
    Commit --> SuccessFlash[Gumawa ng Success Alert: '+X pcs for item']
    SuccessFlash --> Redirect[I-redirect pabalik sa Stock tab]
```

---

## 3. Stock Out Flow (Pag-dispatch ng Stock na may Safety Check)

Kapag naglabas ng items para sa delivery, sales order, o bawas sa bodega:

```mermaid
flowchart TD
    Start([User nag-submit ng Stock Out form]) --> FindProd[Hanapin ang produkto gamit ang SKU]
    FindProd --> StockCheck{Sapat ba ang stock?<br/>Available >= Requested?}
    StockCheck -- Hindi Sapat (Insufficient) --> InsufficientAlert[Ibalik na may Error Alert:<br/>'Kulang ang stock para sa item!']
    StockCheck -- Sapat (May supply pa) --> TxBegin[Simulan ang Firestore atomic commit]
    TxBegin --> Decr[Bawasan ang Product quantity sa Firestore]
    Decr --> LogOut[Magtala ng StockMovement type='out' at dispatch details]
    LogOut --> SaveNotification[Gumawa ng persistent movement o threshold notification]
    SaveNotification --> TxDone[I-commit ang product update, movement, notification, at PO update nang sabay]
    TxDone --> ThresholdCheck{May bagong threshold ba na naabot?}
    ThresholdCheck -- Kritikal --> CriticalNotice[Magpakita ng restock modal at magpadala ng critical alert]
    ThresholdCheck -- Low o early warning --> ThresholdNotice[Mag-update ng notification feed at magpadala ng OnePass alert kung naka-enable]
    ThresholdCheck -- Wala --> MovementNotice[Magpadala ng ordinaryong movement notice kung naka-enable]
    CriticalNotice --> FlashOut[Ipakita ang success alert]
    ThresholdNotice --> FlashOut
    MovementNotice --> FlashOut
    FlashOut --> Done([Matagumpay na natapos])
```

---

## 4. Purchase Order Flow (Custom Quantity, Walang Stock Inflation)

Kapag low-stock ang item, maaaring gumawa ang operator ng purchase order na may custom quantity:

```mermaid
flowchart TD
    A[Low Stock Item natukoy sa Firestore] --> B[Pinindot ang Create order]
    B --> C[Pumili ng custom quantity at notes]
    C --> D{May naka-link bang Official Supplier?}
    D -- Wala --> E[Ibalik ang validation error]
    D -- May Supplier --> F[Gumawa ng purchase_orders document]
    F --> G[Panatilihin ang kasalukuyang on-hand quantity]
    G --> H[Pag dumating ang delivery, i-record ito sa Stock In]
    H --> I[Atomically i-update ang product at gumawa ng stock movement]
```

---

## 5. Supplier Management Flow (Add, Edit, Delete)

```mermaid
flowchart TD
    A[User pinindot ang 'Add Supplier'] --> B[Lilitaw ang Add Supplier Modal]
    B --> C[I-type ang business contacts, store address, owner contacts, at supplied items]
    C --> D[I-submit ang form sa POST /suppliers]
    D --> E{Validation Check:<br/>Unique ba ang name? Valid email?}
    E -- May duplicate o kulang --> F[Ibalik ang error banner sa screen]
    E -- Lahat tama --> G[Supplier document na-save sa Firestore]
    G --> H[Ipakita ang success banner at i-close ang modal]
    H --> I[Naka-display na ang bagong supplier sa live table]
    I --> J[Pwedeng piliin bilang official supplier sa Add/Edit Product!]
```

---

## 6. Firestore Notifications Flow

Ang mga stock movement at threshold-crossing notification ay isinusulat sa `notifications` collection sa parehong atomic commit ng stock movement. Ang kasalukuyang live stock warnings ay kinukuwenta mula sa shared product data; ang historical event notifications at read timestamps ay nananatili sa Firestore.

```mermaid
sequenceDiagram
    autonumber
    participant Browser as Browser (topbar.js)
    participant API as /api/notifications
    participant DB as Firebase Firestore

    Browser->>API: GET request tuwing 60 segundo (Background Polling)
    API->>DB: Basahin ang system settings, products, at notifications
    API->>API: Gumawa ng early (2x), low (1x), at critical (1/2x) alerts
    API->>DB: Kunin ang legacy stock movements na wala pang notification record
    DB-->>API: Ibalik ang active alerts at persisted notification history
    API-->>Browser: JSON payload { count, unread, notifications: [...] }
    Browser->>Browser: I-update ang pulang badge sa notification bell
    alt Kapag pinindot ng user ang Bell
        Browser->>Browser: I-render ang Firestore-backed list sa panel
        Browser->>API: POST /api/notifications/{id}/read
        API->>DB: I-save ang read_at timestamp sa notification document
    end
```

## 7. Workspace Settings Flow

Ang currency at default low-stock threshold ay naka-save sa iisang `settings/system` Firestore document. Ang mga product na gumagamit ng default threshold ay sumusunod sa shared value; ang mga produktong may naka-enable na custom reorder point ay nagpapanatili ng sariling threshold. Ang display name at email ay session-only presentation details.

Sa default threshold na 10, ang stock alerts ay nagsisimula sa 20 (early warning), 10 (low stock), at 5 o mas mababa (critical restock). Ang critical state ay lumalabas sa dashboard at sa restock modal, at lumilikha ng OnePass alert kapag may stock-out na tumawid sa critical boundary at naka-enable ang integration.
