# PHP-Microdata

<div align="center" style="display: flex; justify-content: center; align-items: center; gap: 15px; margin-bottom:1em">
  <img src="public/assets/icons/Logo-PHP_Microdata.jpeg" alt="Logo" height="80" style="margin-right:15px">
  <img src="public/assets/icons/Logo-SCF.jpeg" alt="UI-UX" width="80" height="80" style="margin-right:15px">
  <img src="public/assets/icons/Logo-PHP_v9.jpeg" alt="SCF" width="80" height="80">
</div>

Build your micro system with PHP8 and FFi support, ready to up and running with FrankenPHP

#### How to run: please read [docs/php-microdata.md](./docs/php-microdata.md)

#### Testing Results: please read [TEST.txt](./test/TEST.txt) or [TEST_SUMMARY.json](./test/TEST_SUMMARY.json)

##### Requirements: PHP 8.5.12+, Golang go1.26.1, rustc 1.94.1, OS: Linux/Mac

##### Developed On: PHP 8.6.0RC3, go1.26.3 linux/amd64, rustc 1.96.0, psql (PostgreSQL) 16.14, OS: Linux

##### Database sample: [employees](https://github.com/datacharmer/test_db)

### Youtube Shorts Video - Intro
[![Video](public/Screenshot-monitoring.png)](https://youtube.com/shorts/WVvvNRYYdyg?feature=share)

### Few Shot Ideas
* PHP and Go collaboration can be achieved primarily through PHP's FFI (Foreign Function Interface) or by embedding PHP within Go using FrankenPHP, with the latter being the modern, supported approach.
* FrankenPHP, a modern PHP app server written in Go, provides a more robust integration path by allowing developers to write PHP extensions directly in Go without writing C code.

### Screenshots
![Login](public/Screenshot-login.png) 
![LockScreen](public/Screenshot-lock-screen.png) 
![Dashboard](public/Screenshot-dashboard.png) 

### Framework Concept and Specifications
#### Core Architecture & Integration
* **Hybrid Execution Engine:** High-performance PHP-Golang integration utilizing **FFI (Foreign Function Interface)** and **FrankenPHP** for shared memory and Go-native execution speeds.
* **Flexible Deployment Artifacts:** Capability to package applications as **Portable Standalone Binaries** or optimized, production-ready **OCI-compliant Docker images**.

#### Security & Validation
* **Zero-Trust Security Layer:** Strict, identity-based access control requiring validated credentials for all service interactions. This layer incorporates **Go-native validation and sanitization**, leveraging high-speed Go libraries to scrub and verify all incoming request payloads before they reach the application logic.
* **Model-Driven Microservices:** A **Schema-First** architecture featuring robust **Struct-based validation** designed specifically for high-integrity microservice development.

#### Data & Modularity
* **Dynamic Persistence Layer:** A decoupled database abstraction allowing for **context-aware connection switching** and runtime database reconfiguration.
* **Versioned Modular Architecture:** Native support for **API and module versioning** to enable seamless horizontal scaling and long-term maintainability.

#### System Operations
* **Unified Task Scheduling:** A dedicated PHP-based **Internal Scheduler** to manage background tasks and cron logic without requiring external system dependencies.
* **Native Observability:** Integrated telemetry with built-in exporters for **Prometheus metrics** and deep integration with **Traefik** for real-time traffic monitoring.


#### Architectural Synergies: PHP & Go Integration

* **Optimized Execution Bridging:** Leveraging **PHP’s FFI (Foreign Function Interface)** and **FrankenPHP** to bridge the gap between PHP’s rapid development cycle and Go’s low-level performance. By embedding PHP within a Go-native server, we eliminate the traditional CGI/FPM overhead in favor of shared-memory execution.
* **Go-Native Extension Development:** Utilizing **FrankenPHP** as the primary integration path to replace legacy C-based extensions. This allows our team to build high-performance system components—such as custom encryption, protocol handling, or data processing—directly in Go while maintaining a clean, familiar interface for the PHP application layer.
* **Simplified Runtime Portability:** Moving beyond traditional LAMP/LEMP stacks by consolidating the entire runtime into a single, Go-managed process. This simplifies horizontal scaling and ensures that the environment remains identical across development, staging, and production.