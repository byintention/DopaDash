# **DopaDash - Your Personal Dashboard**

## **Project Overview**

A secure, modern personal dashboard built with PHP, Vue.js, and SQLite3. Features user authentication, widget-based layout, and interface customisation.

## **Included Widgets**

- Server Status
- Quotes
- Goals
- Habit Tracker
- RSS Feed
- WordPress CVE (MainWP plugin inventory checked against WPVulnerability)
- Basecamp API - list projects, lists your open tasks - https://launchpad.37signals.com/integrations
- Time Tracking


## **Widget development**

### **Development Setup**
```bash
# Clone and navigate to project
cd Dashboard

# First run creates an admin account. Sign in and set a new password
# when prompted. Bootstrap password for a fresh database: admin123
```

### Creating additional accounts

Public registration is disabled. Create users from the server CLI:

```bash
php bin/create-user.php <username> <email> <password>
```

Passwords must be at least 10 characters and cannot use the bootstrap default.

## Development

Requires PHP 8.3 and Node 20.

### Start composer development server (from project root)
php -S localhost:8080 -t public

### Start vite server (from project root)
npm run dev  

### Access in browser
Open http://localhost:5173


## Production 

### Start vite server (from project root)
npm run build 

### Access in browser
Open http://localhost:8080