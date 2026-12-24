# Service Guide: CodeIgniter 4 WebApp

## 1. Directory Layout & Roles

The web application backend is located in the root repository and follows standard CodeIgniter 4 conventions:

```text
app/
├── Config/               # Routes, Filters, Session, Database, and Shield configs
├── Controllers/
│   ├── Api/              # REST JSON API Controllers (Chat, Settings, Conversations, Personas, Folders, User)
│   ├── Chat.php          # Main chat view controller
│   └── Landing.php       # Public SEO landing pages
├── Database/
│   └── Migrations/       # Database migrations (Shield + App schema)
├── Models/
│   ├── Auth/             # UserModel (extends Shield UserModel with avatar and bio support)
│   ├── ConversationModel.php  # Conversation metadata, UUID, soft deletion, folders
│   ├── FolderModel.php        # User organizational folders
│   ├── MessageModel.php       # Immutable chat history (ordered by created_at, id ASC)
│   ├── PersonaModel.php       # Custom AI system personas
│   └── UserSettingModel.php   # AES-256 encrypted provider keys & slot settings (1-7)
└── Views/
    ├── auth/             # Custom login, registration, and password recovery views
    ├── chat/             # Chat workspace, sidebar, and slot configuration modals
    └── landing/          # Features, How It Works, Models, Docker setup, FAQ
```

---

## 2. Essential Spark CLI Commands

Run these inside the container (`docker compose exec coder-webapp <command>`) or natively:

```bash
# Display system information and routes
php spark routes

# Run all pending migrations
php spark migrate --all

# Create a new migration
php spark make:migration AddTelemetryToMessages

# Clear system logs safely
php spark logs:clear
```

---

## 3. Shield Authentication & Route Protection

All private and API routes are guarded by filters in `app/Config/Routes.php`:
- `session`: Enforces authenticated session provided by CodeIgniter Shield.
- Custom User Model: `App\Models\Auth\UserModel` extends `CodeIgniter\Shield\Models\UserModel` to enable `avatar` and `bio` attributes on the User entity while preserving full Shield identity management.
- Protection: State-changing operations validate user ownership through model scopes (e.g. `where('user_id', auth()->id())`) preventing IDOR vulnerabilities.
