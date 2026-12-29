<?php
require_once '../includes/auth_session.php';
require_once '../includes/db.php';

// Check permissions before including header to allow clean header() redirection
if (!canAccessPage('settings.php')) {
    header("Location: ../index.php");
    exit;
}

$db = new Database();
$successMsg = '';
$errorMsg = '';
$activeTab = isset($_GET['tab']) && in_array($_GET['tab'], ['general', 'users'], true)
    ? $_GET['tab']
    : 'general';

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['save_general'])) {
        $data = [
            'school_name' => $_POST['school_name'],
            'address_tagline' => $_POST['address_tagline'],
            'school_address' => $_POST['school_address'],
            'school_contact' => $_POST['school_contact'],
            'semis_code' => $_POST['semis_code'],
            'headmaster_name' => $_POST['headmaster_name']
        ];
        if ($db->updateSchoolSettings($data)) {
            $logoUpdated = false;
            // Handle Logo Upload
            if (isset($_FILES['school_logo']) && $_FILES['school_logo']['error'] == 0) {
                $allowed = ['png', 'jpg', 'jpeg'];
                $ext = strtolower(pathinfo($_FILES['school_logo']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, $allowed)) {
                    // Create unique filename to avoid browser caching issues
                    $new_filename = 'school_logo_' . time() . '.' . $ext;
                    $target_rel = 'uploads/' . $new_filename;
                    $target_abs = __DIR__ . '/../' . $target_rel;
                    
                    $upload_dir = dirname($target_abs);
                    if (!is_dir($upload_dir) && !mkdir($upload_dir, 0755, true) && !is_dir($upload_dir)) {
                        $errorMsg = "Settings updated, but the uploads folder could not be created.";
                    }

                    if (empty($errorMsg) && move_uploaded_file($_FILES['school_logo']['tmp_name'], $target_abs)) {
                        // Update the logo path in the database settings
                        if ($db->updateSchoolSettings(['school_logo' => $target_rel])) {
                            $logoUpdated = true;
                        } else {
                            $errorMsg = "Settings updated, but the logo path could not be saved.";
                        }
                    } elseif (empty($errorMsg)) {
                        $errorMsg = "Settings updated, but Logo upload failed.";
                    }
                } else {
                     $errorMsg = "Invalid logo format. Only PNG, JPG allowed.";
                }
            }

            if (empty($errorMsg)) {
                $successMsg = $logoUpdated ? "School settings and Logo updated successfully!" : "School settings updated successfully!";
            }
        } else {
            $errorMsg = "Failed to update settings.";
        }
    } elseif (isset($_POST['add_user'])) {
        $username = $_POST['username'];
        $password = $_POST['password'];
        $role = $_POST['role'];
        $profileImage = '';

        // Handle Profile Image Upload
        if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] == 0) {
            $allowed = ['png', 'jpg', 'jpeg'];
            $ext = strtolower(pathinfo($_FILES['profile_image']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, $allowed)) {
                $new_filename = 'profile_' . time() . '_' . rand(1000, 9999) . '.' . $ext;
                $target_rel = 'uploads/profiles/' . $new_filename;
                $target_abs = __DIR__ . '/../' . $target_rel;
                if (!is_dir(dirname($target_abs))) {
                    mkdir(dirname($target_abs), 0755, true);
                }
                if (move_uploaded_file($_FILES['profile_image']['tmp_name'], $target_abs)) {
                    $profileImage = $target_rel;
                }
            }
        }

        $result = $db->createUserRole(0, $role, $username, $password, [], $profileImage);
        if ($result['success']) {
            $successMsg = "User created successfully!";
        } else {
            $errorMsg = $result['message'];
        }
    } elseif (isset($_POST['update_user'])) {
        $id = $_POST['user_id'];
        $username = $_POST['username'];
        $password = $_POST['password']; // Optional password change
        $role = $_POST['role'];
        $profileImage = null;

        // Handle Profile Image Upload
        if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] == 0) {
            $allowed = ['png', 'jpg', 'jpeg'];
            $ext = strtolower(pathinfo($_FILES['profile_image']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, $allowed)) {
                $new_filename = 'profile_' . time() . '_' . rand(1000, 9999) . '.' . $ext;
                $target_rel = 'uploads/profiles/' . $new_filename;
                $target_abs = __DIR__ . '/../' . $target_rel;
                if (!is_dir(dirname($target_abs))) {
                    mkdir(dirname($target_abs), 0755, true);
                }
                if (move_uploaded_file($_FILES['profile_image']['tmp_name'], $target_abs)) {
                    $profileImage = $target_rel;
                }
            }
        }

        $result = $db->updateUserRoleById($id, $role, $username, $password, [], $profileImage);
        if ($result['success']) {
            $successMsg = "User updated successfully!";
        } else {
            $errorMsg = $result['message'];
        }
    } elseif (isset($_POST['delete_user'])) {
        $id = $_POST['user_id'];
        $result = $db->deleteUserRoleById($id);
        if ($result['success']) {
            $successMsg = "User deleted successfully!";
        } else {
            $errorMsg = $result['message'];
        }
    }
}

require_once '../includes/header.php';


$settings = $db->getSchoolSettings();
?>

<div class="px-4 md:px-8 py-8 w-full">
    <div class="max-w-[1600px] mx-auto">
        <h2 class="text-3xl font-bold text-gray-800 dark:text-gray-100 mb-8 flex items-center gap-3">
            <div class="p-3 bg-teal-100 dark:bg-teal-900 rounded-lg text-teal-600 dark:text-teal-400">
                <i class="fas fa-cog"></i>
            </div>
            Settings
        </h2>

        <?php if ($successMsg): ?>
            <div class="bg-green-100 dark:bg-green-900/20 border-l-4 border-green-500 text-green-700 dark:text-green-400 p-4 mb-6 rounded shadow-sm flex items-center justify-between" role="alert">
                <div class="flex items-center gap-2">
                    <i class="fas fa-check-circle"></i>
                    <span><?php echo $successMsg; ?></span>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($errorMsg): ?>
            <div class="bg-red-100 dark:bg-red-900/20 border-l-4 border-red-500 text-red-700 dark:text-red-400 p-4 mb-6 rounded shadow-sm flex items-center justify-between" role="alert">
                 <div class="flex items-center gap-2">
                    <i class="fas fa-exclamation-circle"></i>
                    <span><?php echo $errorMsg; ?></span>
                </div>
            </div>
        <?php endif; ?>

        <!-- Vertical Layout: Sidebar + Content -->
        <div class="flex flex-col lg:flex-row gap-6 items-start">
            <!-- Left Sidebar Navigation -->
            <div class="w-full lg:w-64 flex-shrink-0">
                <div class="bg-white dark:bg-gray-900 rounded-xl shadow-lg border border-gray-100 dark:border-gray-800 overflow-hidden sticky top-6">
                    <div class="p-4 border-b border-gray-100 dark:border-gray-800">
                        <h3 class="font-bold text-gray-700 dark:text-gray-300 text-sm uppercase tracking-wide">Navigation</h3>
                    </div>
                    <nav class="p-2">
                        <a href="?tab=general" class="flex items-center gap-3 px-4 py-3 mb-1 rounded-lg text-sm font-medium transition-all <?php echo $activeTab === 'general' ? 'bg-teal-50 dark:bg-teal-900/30 text-teal-700 dark:text-teal-400 border-l-4 border-teal-600' : 'text-gray-600 dark:text-gray-400 hover:bg-gray-50 dark:hover:bg-gray-800'; ?>">
                            <i class="fas fa-school w-5 text-center"></i>
                            <span>General Settings</span>
                        </a>
                        <a href="?tab=users" class="flex items-center gap-3 px-4 py-3 mb-1 rounded-lg text-sm font-medium transition-all <?php echo $activeTab === 'users' ? 'bg-teal-50 dark:bg-teal-900/30 text-teal-700 dark:text-teal-400 border-l-4 border-teal-600' : 'text-gray-600 dark:text-gray-400 hover:bg-gray-50 dark:hover:bg-gray-800'; ?>">
                            <i class="fas fa-users-cog w-5 text-center"></i>
                            <span>User Management</span>
                        </a>
                        </nav>
                </div>
            </div>

            <!-- Right Content Area -->
            <div class="flex-1 w-full bg-white dark:bg-gray-900 rounded-xl shadow-lg border border-gray-100 dark:border-gray-800 overflow-hidden p-6 md:p-8">

                <?php if ($activeTab === 'general'): ?>
                    <form action="?tab=general" method="POST" class="space-y-6" enctype="multipart/form-data">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div class="col-span-1 md:col-span-2">
                                <label class="block text-sm font-medium text-gray-700 mb-2">School Name</label>
                                <input type="text" name="school_name" value="<?php echo htmlspecialchars($settings['school_name']); ?>" required
                                    class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-teal-500 focus:border-teal-500">
                                <p class="text-xs text-gray-500 mt-1">This name will appear on all reports, attendance sheets, and the login page.</p>
                            </div>
                            
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Address / Tagline</label>
                                <input type="text" name="address_tagline" value="<?php echo htmlspecialchars($settings['address_tagline']); ?>"
                                    class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-teal-500 focus:border-teal-500">
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Full School Address</label>
                                <input type="text" name="school_address" value="<?php echo htmlspecialchars(isset($settings['school_address']) ? $settings['school_address'] : ''); ?>"
                                    class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-teal-500 focus:border-teal-500">
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">School Contact No.</label>
                                <input type="text" name="school_contact" value="<?php echo htmlspecialchars(isset($settings['school_contact']) ? $settings['school_contact'] : ''); ?>"
                                    class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-teal-500 focus:border-teal-500">
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">SEMIS Code</label>
                                <input type="text" name="semis_code" value="<?php echo htmlspecialchars(isset($settings['semis_code']) ? $settings['semis_code'] : ''); ?>"
                                    class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-teal-500 focus:border-teal-500">
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">PRINCIPAL Name / Signature Text</label>
                                <input type="text" name="headmaster_name" value="<?php echo htmlspecialchars($settings['headmaster_name']); ?>" required
                                    class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-teal-500 focus:border-teal-500">
                                <p class="text-xs text-gray-500 mt-1">Text to display at the bottom of reports (e.g. "PRINCIPAL Signature").</p>
                            </div>

                            <div class="col-span-1 md:col-span-2">
                                <label class="block text-sm font-medium text-gray-700 mb-2">School Logo</label>
                                <div class="flex items-center gap-4">
                                    <div class="w-16 h-16 border rounded-lg flex items-center justify-center bg-gray-50 overflow-hidden">
                                        <?php 
                                        $logoUrl = (!empty($settings['school_logo']) && file_exists(__DIR__ . '/../' . $settings['school_logo']))
                                                   ? '../' . $settings['school_logo'] 
                                                   : '../assets/img/logo.jpg'; 
                                        ?>
                                        <?php $logoPreviewVer = file_exists($logoUrl) ? filemtime($logoUrl) : '1'; ?>
                                        <img id="logo_preview" src="<?php echo $logoUrl; ?>?v=<?php echo $logoPreviewVer; ?>" alt="Current Logo" class="max-w-full max-h-full object-contain">
                                    </div>
                                    <div class="flex-1">
                                        <input type="file" name="school_logo" id="school_logo_input" accept="image/png, image/jpeg" onchange="previewLogo(this)"
                                            class="block w-full text-sm text-gray-500
                                            file:mr-4 file:py-2 file:px-4
                                            file:rounded-full file:border-0
                                            file:text-sm file:font-semibold
                                            file:bg-teal-50 file:text-teal-700
                                            hover:file:bg-teal-100">
                                        <p class="text-xs text-gray-500 mt-1">Upload to replace the current school logo (PNG/JPG). This will update the logo everywhere.</p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="pt-4 border-t flex justify-end">
                            <button type="submit" name="save_general" class="bg-teal-600 hover:bg-teal-700 text-white font-bold py-3 px-8 rounded-lg transition-colors shadow-md flex items-center gap-2">
                                <i class="fas fa-save"></i> Save Changes
                            </button>
                        </div>
                    </form>
                <?php elseif ($activeTab === 'users'): ?>
                    <div class="space-y-6">
                        <div class="flex justify-between items-center mb-6">
                            <div>
                                <h3 class="text-xl font-bold text-gray-800">System Users</h3>
                                <p class="text-sm text-gray-500">Manage standalone users and their access roles.</p>
                            </div>
                            <button onclick="openAddUserModal()" class="bg-teal-600 hover:bg-teal-700 text-white px-4 py-2 rounded-lg font-bold transition-colors flex items-center gap-2 shadow-sm">
                                <i class="fas fa-user-plus"></i> Add New User
                            </button>
                        </div>

                        <div class="overflow-x-auto rounded-xl border border-gray-100 shadow-sm">
                            <table class="w-full text-left">
                                <thead class="bg-gray-50 text-gray-600 uppercase text-xs font-bold">
                                    <tr>
                                        <th class="px-6 py-4">User</th>
                                        <th class="px-6 py-4">Role</th>
                                        <th class="px-6 py-4">Linked To</th>
                                        <th class="px-6 py-4 text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 bg-white">
                                    <?php 
                                    $allRoles = $db->getAllUserRoles();
                                    foreach ($allRoles as $user): 
                                        $linkedTo = "Standalone Account";
                                        if ($user['teacher_id'] > 0) {
                                            $teacher = $db->getTeacher($user['teacher_id']);
                                            $linkedTo = $teacher ? htmlspecialchars($teacher['name']) . " (Teacher)" : "Unknown Teacher";
                                        }
                                    ?>
                                        <tr class="hover:bg-gray-50 transition-colors">
                                            <td class="px-6 py-4">
                                                <div class="flex items-center gap-3">
                                                    <div class="w-10 h-10 rounded-full bg-teal-100 dark:bg-teal-900 flex items-center justify-center overflow-hidden border border-gray-200 dark:border-gray-700">
                                                        <?php if (!empty($user['profile_image'])): ?>
                                                            <?php $userAvatarVer = file_exists('../' . $user['profile_image']) ? filemtime('../' . $user['profile_image']) : '1'; ?>
                                                            <img src="../<?php echo $user['profile_image']; ?>?v=<?php echo $userAvatarVer; ?>" alt="Avatar" class="w-full h-full object-cover">
                                                        <?php else: ?>
                                                            <i class="fas fa-user text-teal-600 dark:text-teal-400"></i>
                                                        <?php endif; ?>
                                                    </div>
                                                    <span class="font-semibold text-gray-800"><?php echo htmlspecialchars($user['username']); ?></span>
                                                </div>
                                            </td>
                                            <td class="px-6 py-4">
                                                <span class="px-2.5 py-1 rounded-full text-xs font-bold uppercase <?php echo $user['role'] === 'Admin' ? 'bg-indigo-100 text-indigo-700' : ($user['role'] === 'Editor' ? 'bg-teal-100 text-teal-700' : 'bg-gray-100 text-gray-700'); ?>">
                                                    <?php echo htmlspecialchars($user['role']); ?>
                                                </span>
                                            </td>
                                            <td class="px-6 py-4 text-sm text-gray-500"><?php echo $linkedTo; ?></td>
                                            <td class="px-6 py-4 text-right">
                                                <div class="flex justify-end gap-2">
                                                    <button onclick='openEditUserModal(<?php echo json_encode($user); ?>)' class="p-2 text-blue-600 hover:bg-blue-50 rounded-lg transition-colors" title="Edit User">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                    <button onclick="confirmDeleteUser(<?php echo $user['id']; ?>, '<?php echo htmlspecialchars($user['username']); ?>')" class="p-2 text-red-600 hover:bg-red-50 rounded-lg transition-colors" title="Delete User">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>

                                    <?php if (empty($allRoles)): ?>
                                        <tr>
                                            <td colspan="4" class="px-6 py-12 text-center text-gray-500 italic">No system users found.</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Add User Modal -->
<div id="addUserModal" class="fixed inset-0 bg-black/50 z-[100] hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-2xl max-w-md w-full overflow-hidden transition-all transform scale-95 opacity-0" id="addUserModalContent">
        <div class="px-6 py-4 border-b flex items-center justify-between bg-gray-50">
            <h3 class="font-bold text-gray-800 flex items-center gap-2">
                <i class="fas fa-user-plus text-teal-600"></i> Add New System User
            </h3>
            <button onclick="closeAddUserModal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form action="?tab=users" method="POST" class="p-6 space-y-4" enctype="multipart/form-data">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Username</label>
                <input type="text" name="username" required placeholder="User's login name"
                    class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-teal-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Password</label>
                <input type="password" name="password" required placeholder="Min 4 characters" minlength="4"
                    class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-teal-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Role</label>
                <select name="role" required class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-teal-500">
                    <option value="Admin">Admin (Full Access)</option>
                    <option value="Viewer">Viewer (Read Only)</option>
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Profile Picture (Optional)</label>
                <input type="file" name="profile_image" accept="image/png, image/jpeg"
                    class="w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-teal-50 file:text-teal-700 hover:file:bg-teal-100">
            </div>
            <div class="pt-4 flex justify-end gap-3">
                <button type="button" onclick="closeAddUserModal()" class="px-4 py-2 text-gray-600 hover:bg-gray-100 rounded-lg transition-colors">Cancel</button>
                <button type="submit" name="add_user" class="px-6 py-2 bg-teal-600 hover:bg-teal-700 text-white font-bold rounded-lg shadow-md transition-colors">
                    Create User
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Edit User Modal -->
<div id="editUserModal" class="fixed inset-0 bg-black/50 z-[100] hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-2xl max-w-md w-full overflow-hidden transition-all transform scale-95 opacity-0" id="editUserModalContent">
        <div class="px-6 py-4 border-b flex items-center justify-between bg-gray-50">
            <h3 class="font-bold text-gray-800 flex items-center gap-2">
                <i class="fas fa-user-edit text-indigo-600"></i> Edit System User
            </h3>
            <button onclick="closeEditUserModal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form action="?tab=users" method="POST" class="p-6 space-y-4" enctype="multipart/form-data">
            <input type="hidden" name="user_id" id="edit_user_id">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Username</label>
                <input type="text" name="username" id="edit_username" required
                    class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-teal-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">New Password (Leave blank to keep current)</label>
                <input type="password" name="password" placeholder="New password (optional)" minlength="4"
                    class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-teal-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Role</label>
                <select name="role" id="edit_role" required class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-teal-500">
                    <option value="Admin">Admin (Full Access)</option>
                    <option value="Viewer">Viewer (Read Only)</option>
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Change Profile Picture (Optional)</label>
                <div class="flex items-center gap-4">
                    <div id="edit_user_avatar_preview" class="w-12 h-12 rounded-full bg-gray-100 flex items-center justify-center overflow-hidden border">
                        <i class="fas fa-user text-gray-400"></i>
                    </div>
                    <input type="file" name="profile_image" accept="image/png, image/jpeg" onchange="previewEditAvatar(this)"
                        class="w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100">
                </div>
            </div>
            <div class="pt-4 flex justify-end gap-3">
                <button type="button" onclick="closeEditUserModal()" class="px-4 py-2 text-gray-600 hover:bg-gray-100 rounded-lg transition-colors">Cancel</button>
                <button type="submit" name="update_user" class="px-6 py-2 bg-indigo-600 hover:bg-indigo-700 text-white font-bold rounded-lg shadow-md transition-colors">
                    Save Changes
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Delete User Form (Hidden) -->
<form id="deleteUserForm" action="?tab=users" method="POST" class="hidden">
    <input type="hidden" name="user_id" id="delete_user_id">
    <input type="hidden" name="delete_user" value="1">
</form>

                </div> <!-- End of content area bg-white -->
            </div> <!-- End of flex-1 content column -->
        </div> <!-- End of flex layout (sidebar + content) -->
    </div> <!-- End of max-w-7xl mx-auto -->
</div> <!-- End of container -->

<script>
function openAddUserModal() {
    const modal = document.getElementById('addUserModal');
    const content = document.getElementById('addUserModalContent');
    modal.classList.remove('hidden');
    setTimeout(() => {
        content.classList.remove('scale-95', 'opacity-0');
        content.classList.add('scale-100', 'opacity-100');
    }, 10);
}

function closeAddUserModal() {
    const modal = document.getElementById('addUserModal');
    const content = document.getElementById('addUserModalContent');
    content.classList.remove('scale-100', 'opacity-100');
    content.classList.add('scale-95', 'opacity-0');
    setTimeout(() => modal.classList.add('hidden'), 300);
}

function openEditUserModal(user) {
    document.getElementById('edit_user_id').value = user.id;
    document.getElementById('edit_username').value = user.username;
    document.getElementById('edit_role').value = user.role;
    
    // Set preview
    const preview = document.getElementById('edit_user_avatar_preview');
    if (user.profile_image) {
        preview.innerHTML = `<img src="../${user.profile_image}?v=${Date.now()}" class="w-full h-full object-cover">`;
    } else {
        preview.innerHTML = `<i class="fas fa-user text-gray-400"></i>`;
    }
    
    const modal = document.getElementById('editUserModal');
    const content = document.getElementById('editUserModalContent');
    modal.classList.remove('hidden');
    setTimeout(() => {
        content.classList.remove('scale-95', 'opacity-0');
        content.classList.add('scale-100', 'opacity-100');
    }, 10);
}

function closeEditUserModal() {
    const modal = document.getElementById('editUserModal');
    const content = document.getElementById('editUserModalContent');
    content.classList.remove('scale-100', 'opacity-100');
    content.classList.add('scale-95', 'opacity-0');
    setTimeout(() => modal.classList.add('hidden'), 300);
}

function confirmDeleteUser(id, username) {
    if (confirm('Are you sure you want to delete the user "' + username + '"? This action cannot be undone.')) {
        document.getElementById('delete_user_id').value = id;
        document.getElementById('deleteUserForm').submit();
    }
}

/**
 * LOGO PREVIEW LOGIC
 */
function previewLogo(input) {
    const preview = document.getElementById('logo_preview');
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            preview.src = e.target.result;
            // Add a small bounce effect for feedback
            preview.classList.add('scale-110');
            setTimeout(() => preview.classList.remove('scale-110'), 300);
        }
        reader.readAsDataURL(input.files[0]);
    }
}

function previewEditAvatar(input) {
    const preview = document.getElementById('edit_user_avatar_preview');
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            preview.innerHTML = `<img src="${e.target.result}" class="w-full h-full object-cover">`;
        }
        reader.readAsDataURL(input.files[0]);
    }
}
</script>

<?php include '../includes/footer.php'; ?>
