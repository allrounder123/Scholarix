# Scholarix – AI-Powered Scholarship Discovery Portal

Scholarix is a web-based scholarship discovery platform designed to help students find scholarship opportunities according to their academic background, preferred study destination, degree level, and funding requirements.

The platform combines database-based scholarship management with AI-assisted live scholarship discovery to make the search process easier and more accessible.

## Key Features

- **Smart Scholarship Search:** Search for scholarships using keywords and natural-language queries.
- **AI-Assisted Discovery:** Uses Tavily and Google Gemini integrations to support scholarship discovery.
- **Advanced Filters:** Filter opportunities by country, degree level, funding type, academic field, nationality, deadlines, and English language requirements.
- **Live Scholarship Discovery:** Find additional opportunities from online sources.
- **Saved Scholarships:** Save interesting scholarships for later.
- **Student Dashboard:** Manage scholarship searches and saved opportunities.
- **Admin Management:** Manage, review, and verify scholarship records.
- **Source Transparency:** Live search results are clearly identified as unverified until their details are confirmed.

## Technology Stack

- **Backend:** PHP, Laravel 13
- **Frontend:** Blade, HTML, CSS, JavaScript, Bootstrap
- **Database:** SQLite
- **AI Integration:** Google Gemini
- **Web Search:** Tavily API
- **Development Environment:** XAMPP

## Installation and Setup

### 1. Clone the Repository

```bash
git clone https://github.com/allrounder123/Scholarix.git
cd Scholarix/portal
```

### 2. Install Dependencies

```bash
composer install
npm install
```

### 3. Configure Environment

Copy the example environment file:

```bash
cp .env.example .env
```

On Windows PowerShell, you can use:

```powershell
Copy-Item .env.example .env
```

### 4. Generate Application Key

```bash
php artisan key:generate
```

### 5. Configure Database

Configure SQLite in your `.env` file and ensure the SQLite database file exists.

Then run:

```bash
php artisan migrate
```

### 6. Configure API Keys

Add your own API credentials to `.env` if you want to use live scholarship discovery and AI features.

Never upload your actual API keys or `.env` file to GitHub.

### 7. Build Frontend Assets

```bash
npm run build
```

### 8. Run the Application

```bash
php artisan serve
```

Open the local application at:

http://127.0.0.1:8000

## Important Note

Live scholarship discovery results are not automatically verified. Students should confirm scholarship eligibility, deadlines, funding details, and application requirements through the relevant official sources.

## Project Purpose

Scholarix aims to simplify scholarship discovery by bringing scholarship search, filtering, saving, and AI-assisted discovery together in one platform.

## Developer

**Shanza Bukhari**

GitHub: [@allrounder123](https://github.com/allrounder123)

---

*Scholarix – Discover Opportunities. Build Your Future.*
