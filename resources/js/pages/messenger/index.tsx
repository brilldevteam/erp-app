import { useState, useEffect, useRef, useMemo } from 'react';
import { Head, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Separator } from '@/components/ui/separator';
import { EmojiPicker } from '@/components/ui/emoji-picker';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';

import {
    MessageCircle,
    Send,
    Search,
    User as UserIcon,
    Smile,
    Paperclip,
    X,
    Download,
    Edit,
    Trash2,
    Check,
    CheckCheck,
    MoreVertical,
    Pin,
    PinOff,
    Star,
    ArrowLeft,
} from 'lucide-react';

import { getImagePath, getAdminSetting } from '@/utils/helpers';

interface Message {
    id: number | string;
    sender_id: number;
    receiver_id: number;
    message: string;
    body?: string;
    attachment?: string;
    is_read: boolean;
    created_at: string;
    updated_at: string;
    sender: {
        id: number;
        name: string;
        email: string;
        avatar?: string;
    };
    receiver: {
        id: number;
        name: string;
        email: string;
        avatar?: string;
    };
    _tempFile?: File | null;
}

interface ChatUser {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    last_message?: Message;
    unread_count: number;
    is_online: boolean;
    presence_status?: 'available' | 'away' | 'busy';
}

/** Status a user picked in their sidebar menu (Available / Away / Busy); shown while they are online. */
const presenceDot = (status?: string) =>
    status === 'busy' ? 'bg-red-500' : status === 'away' ? 'bg-amber-500' : 'bg-green-500';
const presenceLabel = (status?: string) =>
    status === 'busy' ? 'Busy' : status === 'away' ? 'Away' : 'Online';

export default function MessengerPage() {
    const { t } = useTranslation();
    const pageProps = usePage().props as any;

    const [selectedUser, setSelectedUser] = useState<ChatUser | null>(null);
    const [newMessage, setNewMessage] = useState('');
    const [searchQuery, setSearchQuery] = useState('');
    const [chatMessages, setChatMessages] = useState<Message[]>([]);
    const [showEmojiPicker, setShowEmojiPicker] = useState(false);

    const [activeTab, setActiveTab] = useState<'users' | 'favorites'>(
        'users'
    );

    const [favoriteUsers, setFavoriteUsers] = useState<number[]>([]);
    const [pinnedUsers, setPinnedUsers] = useState<number[]>([]);
    const [usersState, setUsersState] = useState<ChatUser[]>([]);

    const [editingMessage, setEditingMessage] = useState<
        number | string | null
    >(null);
    const [editText, setEditText] = useState('');

    const [deleteConfirm, setDeleteConfirm] = useState<
        number | string | null
    >(null);
    const [showDeleteDialog, setShowDeleteDialog] = useState(false);
    const [showPinLimitDialog, setShowPinLimitDialog] = useState(false);

    const [selectedFile, setSelectedFile] = useState<File | null>(null);
    const [openDropdown, setOpenDropdown] = useState<
        number | string | null
    >(null);

    const [isLoadingMessages, setIsLoadingMessages] = useState(false);
    const [hasMoreMessages, setHasMoreMessages] = useState(true);
    const [currentPage, setCurrentPage] = useState(1);

    const messagesEndRef = useRef<HTMLDivElement>(null);
    const messagesContainerRef = useRef<HTMLDivElement>(null);
    const fileInputRef = useRef<HTMLInputElement>(null);

    const users: ChatUser[] = pageProps.users || [];
    const messages: Message[] = pageProps.messages || [];
    const selectedUserId = pageProps.selectedUserId;
    const auth = pageProps.auth;

    /*
     * Filter users
     */
    const filteredUsers = useMemo(() => {
        const userList = usersState.length > 0 ? usersState : users;
        const searchLower = searchQuery.toLowerCase();

        let filtered = userList.filter((user: ChatUser) =>
            user.name.toLowerCase().includes(searchLower) ||
            user.email.toLowerCase().includes(searchLower)
        );

        if (activeTab === 'favorites') {
            filtered = filtered.filter((user: ChatUser) =>
                favoriteUsers.includes(user.id)
            );
        }

        return [...filtered].sort((a: ChatUser, b: ChatUser) => {
            const aPinned = pinnedUsers.includes(a.id);
            const bPinned = pinnedUsers.includes(b.id);

            if (aPinned !== bPinned) {
                return aPinned ? -1 : 1;
            }

            const aTime = new Date(
                a.last_message?.created_at || 0
            ).getTime();

            const bTime = new Date(
                b.last_message?.created_at || 0
            ).getTime();

            return bTime - aTime;
        });
    }, [
        users,
        usersState,
        searchQuery,
        activeTab,
        favoriteUsers,
        pinnedUsers,
    ]);

    /*
     * Initial data
     */
    useEffect(() => {
        setChatMessages(messages);

        if (users.length > 0) {
            setUsersState(users);
        }
    }, [messages, users]);

    /*
     * Load favorites and pinned users
     */
    useEffect(() => {
        Promise.all([
            fetch(route('messenger.favorites'), {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    Accept: 'application/json',
                },
            }),
            fetch(route('messenger.pinned'), {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    Accept: 'application/json',
                },
            }),
        ])
            .then(([favResponse, pinnedResponse]) =>
                Promise.all([
                    favResponse.json(),
                    pinnedResponse.json(),
                ])
            )
            .then(([favorites, pinned]) => {
                setFavoriteUsers(favorites);
                setPinnedUsers(pinned);
            })
            .catch((error) => {
                console.error(
                    'Failed to load user preferences:',
                    error
                );
            });
    }, []);

    /*
     * Select initial user
     */
    useEffect(() => {
        if (selectedUserId && users.length > 0) {
            const user = users.find(
                (u: ChatUser) => u.id === selectedUserId
            );

            if (user) {
                setSelectedUser(user);
            }
        }
    }, [selectedUserId, users]);

    /*
     * Scroll to bottom on initial/latest messages
     */
    useEffect(() => {
        if (
            messagesContainerRef.current &&
            currentPage === 1 &&
            chatMessages.length > 0
        ) {
            messagesContainerRef.current.scrollTop =
                messagesContainerRef.current.scrollHeight;
        }
    }, [chatMessages, currentPage]);

    /*
     * Load older messages when scrolling to top
     */
    const handleScroll = (e: React.UIEvent<HTMLDivElement>) => {
        const { scrollTop } = e.currentTarget;

        if (
            scrollTop <= 10 &&
            hasMoreMessages &&
            !isLoadingMessages &&
            selectedUser
        ) {
            const previousScrollHeight =
                e.currentTarget.scrollHeight;

            loadMessages(
                selectedUser.id,
                currentPage + 1,
                false
            ).then(() => {
                setTimeout(() => {
                    if (messagesContainerRef.current) {
                        const newScrollHeight =
                            messagesContainerRef.current.scrollHeight;

                        messagesContainerRef.current.scrollTop =
                            newScrollHeight - previousScrollHeight;
                    }
                }, 50);
            });
        }
    };

    /*
     * Presence heartbeat
     */
    useEffect(() => {
        const updatePresence = async () => {
            try {
                await fetch(
                    route('messenger.update-presence'),
                    {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN':
                                document
                                    .querySelector(
                                        'meta[name="csrf-token"]'
                                    )
                                    ?.getAttribute('content') || '',
                            'X-Requested-With':
                                'XMLHttpRequest',
                            Accept: 'application/json',
                        },
                    }
                );
            } catch (error) {
                console.error(
                    'Failed to update presence:',
                    error
                );
            }
        };

        updatePresence();

        const presenceInterval = setInterval(
            updatePresence,
            120000
        );

        return () => clearInterval(presenceInterval);
    }, []);

    /*
     * Pusher real-time messaging
     */
    useEffect(() => {
        if (!auth.user?.id) {
            return;
        }

        const pusherKey =
            getAdminSetting(
                'pusher_app_key',
                pageProps
            ) || import.meta.env.VITE_PUSHER_APP_KEY;

        const pusherCluster =
            getAdminSetting(
                'pusher_app_cluster',
                pageProps
            ) ||
            import.meta.env.VITE_PUSHER_APP_CLUSTER ||
            'mt1';

        if (!pusherKey) {
            return;
        }

        try {
            const pusher = new Pusher(pusherKey, {
                cluster: pusherCluster,
                forceTLS: true,
            });

            const echo = new Echo({
                broadcaster: 'pusher',
                client: pusher,
            });

            const messageChannel = echo.channel(
                `messenger.${auth.user.id}`
            );

            const presenceChannel =
                echo.channel('messenger');

            messageChannel.listen(
                'MessageSent',
                (e: any) => {
                    const incomingMessage: Message = {
                        id: e.message.id,
                        sender_id: e.message.from_id,
                        receiver_id: e.message.to_id,
                        message: e.message.body,
                        body: e.message.body,
                        attachment:
                            e.message.attachment,
                        is_read: e.message.seen,
                        created_at:
                            e.message.created_at,
                        updated_at:
                            e.message.updated_at,
                        sender: e.sender,
                        receiver: {
                            id: auth.user.id,
                            name: auth.user.name,
                            email: auth.user.email,
                            avatar: auth.user.avatar,
                        },
                    };

                    if (
                        selectedUser?.id ===
                        e.message.from_id
                    ) {
                        setChatMessages((prev) => [
                            ...prev,
                            incomingMessage,
                        ]);
                    }

                    setUsersState((prev) =>
                        prev.map((user) =>
                            user.id === e.message.from_id
                                ? {
                                      ...user,
                                      last_message: {
                                          ...incomingMessage,
                                          body:
                                              e.message.body,
                                      },
                                      unread_count:
                                          selectedUser?.id ===
                                          e.message.from_id
                                              ? 0
                                              : user.unread_count +
                                                1,
                                  }
                                : user
                        )
                    );
                }
            );

            presenceChannel.listen(
                'UserOnline',
                (e: any) => {
                    setUsersState((prev) =>
                        prev.map((user) =>
                            user.id === e.userId
                                ? {
                                      ...user,
                                      is_online: true,
                                  }
                                : user
                        )
                    );
                }
            );

            presenceChannel.listen(
                'UserOffline',
                (e: any) => {
                    setUsersState((prev) =>
                        prev.map((user) =>
                            user.id === e.userId
                                ? {
                                      ...user,
                                      is_online: false,
                                  }
                                : user
                        )
                    );
                }
            );

            return () => {
                echo.leaveChannel(
                    `messenger.${auth.user.id}`
                );
                echo.leaveChannel('messenger');
            };
        } catch (error) {
            console.error(
                'Failed to initialize Pusher:',
                error
            );
        }
    }, [auth.user?.id, selectedUser?.id]);

    /*
     * Online status polling
     */
    useEffect(() => {
        const updateOnlineStatus = async () => {
            try {
                const response = await fetch(
                    route('messenger.online-users'),
                    {
                        headers: {
                            'X-Requested-With':
                                'XMLHttpRequest',
                            Accept: 'application/json',
                        },
                    }
                );

                const onlineUsers =
                    await response.json();

                setUsersState((prev) =>
                    prev.map((user) => {
                        const onlineUser =
                            onlineUsers.find(
                                (ou: any) =>
                                    ou.id === user.id
                            );

                        return onlineUser
                            ? {
                                  ...user,
                                  is_online:
                                      onlineUser.is_online,
                                  presence_status:
                                      onlineUser.presence_status,
                              }
                            : user;
                    })
                );
            } catch {
                // Silently handle polling errors
            }
        };

        const interval = setInterval(
            updateOnlineStatus,
            60000
        );

        return () => clearInterval(interval);
    }, []);

    /*
     * Select user
     */
    const handleUserSelect = async (
        user: ChatUser
    ) => {
        setSelectedUser(user);
        setCurrentPage(1);
        setHasMoreMessages(true);

        setUsersState((prev) =>
            prev.map((u) =>
                u.id === user.id
                    ? { ...u, unread_count: 0 }
                    : u
            )
        );

        await loadMessages(user.id, 1, true);
    };

    /*
     * Load messages
     */
    const loadMessages = async (
        userId: number,
        page: number = 1,
        isNewChat: boolean = false
    ) => {
        if (isLoadingMessages) {
            return;
        }

        setIsLoadingMessages(true);

        try {
            const response = await fetch(
                `${route(
                    'messenger.messages',
                    userId
                )}?page=${page}&per_page=20`,
                {
                    headers: {
                        'X-Requested-With':
                            'XMLHttpRequest',
                        Accept: 'application/json',
                    },
                }
            );

            const data = await response.json();

            const newMessages = data.data || data;
            const hasMore =
                data.next_page_url !== null;

            const formattedMessages: Message[] =
                newMessages.map((message: any) => ({
                    id: message.id,
                    sender_id: message.from_id,
                    receiver_id: message.to_id,
                    message: message.body,
                    body: message.body,
                    attachment:
                        message.attachment,
                    is_read: message.seen,
                    created_at:
                        message.created_at,
                    updated_at:
                        message.updated_at,
                    sender: {
                        id: message.from_user.id,
                        name: message.from_user.name,
                        email: message.from_user.email,
                        avatar:
                            message.from_user.avatar,
                    },
                    receiver: {
                        id: message.to_user.id,
                        name: message.to_user.name,
                        email: message.to_user.email,
                        avatar:
                            message.to_user.avatar,
                    },
                }));

            if (isNewChat) {
                setChatMessages(
                    formattedMessages
                );
            } else {
                setChatMessages((prev) => [
                    ...formattedMessages,
                    ...prev,
                ]);
            }

            setHasMoreMessages(hasMore);
            setCurrentPage(page);
        } catch (error) {
            console.error(
                'Failed to load messages:',
                error
            );
        } finally {
            setIsLoadingMessages(false);
        }
    };

    /*
     * Send message
     */
    const handleSendMessage = (
        e: React.FormEvent
    ) => {
        e.preventDefault();

        if (
            (!newMessage.trim() &&
                !selectedFile) ||
            !selectedUser
        ) {
            return;
        }

        const messageText = newMessage.trim();
        const fileToSend = selectedFile;

        const tempMessage: Message = {
            id: `temp-${Date.now()}`,
            sender_id: auth.user.id,
            receiver_id: selectedUser.id,
            message: messageText,
            body: messageText,
            attachment: fileToSend
                ? `blob:${fileToSend.name}`
                : undefined,
            _tempFile: fileToSend,
            is_read: false,
            created_at:
                new Date().toISOString(),
            updated_at:
                new Date().toISOString(),
            sender: {
                id: auth.user.id,
                name: auth.user.name,
                email: auth.user.email,
                avatar: auth.user.avatar,
            },
            receiver: {
                id: selectedUser.id,
                name: selectedUser.name,
                email: selectedUser.email,
                avatar: selectedUser.avatar,
            },
        };

        setChatMessages((prev) => [
            ...prev,
            tempMessage,
        ]);

        setNewMessage('');
        setSelectedFile(null);

        const formData = new FormData();

        formData.append(
            'receiver_id',
            selectedUser.id.toString()
        );

        if (messageText) {
            formData.append(
                'message',
                messageText
            );
        }

        if (fileToSend) {
            formData.append(
                'attachment',
                fileToSend
            );
        }

        fetch(route('messenger.send'), {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN':
                    document
                        .querySelector(
                            'meta[name="csrf-token"]'
                        )
                        ?.getAttribute('content') || '',
                'X-Requested-With':
                    'XMLHttpRequest',
                Accept: 'application/json',
            },
            body: formData,
        })
            .then((response) => {
                if (!response.ok) {
                    setChatMessages((prev) =>
                        prev.filter(
                            (msg) =>
                                msg.id.toString() !==
                                tempMessage.id.toString()
                        )
                    );
                } else {
                    setUsersState((prev) =>
                        prev.map((user) =>
                            user.id ===
                            selectedUser.id
                                ? {
                                      ...user,
                                      last_message: {
                                          ...tempMessage,
                                          body:
                                              messageText ||
                                              '📎 Attachment',
                                      },
                                  }
                                : user
                        )
                    );
                }
            })
            .catch(() => {
                setChatMessages((prev) =>
                    prev.filter(
                        (msg) =>
                            msg.id.toString() !==
                            tempMessage.id.toString()
                    )
                );
            });
    };

    /*
     * Edit message
     */
    const handleEditMessage = (
        message: Message
    ) => {
        setEditingMessage(message.id);
        setEditText(message.message);
    };

    const handleSaveEdit = async (
        messageId: number | string
    ) => {
        try {
            await fetch(
                route(
                    'messenger.edit-message',
                    messageId
                ),
                {
                    method: 'PUT',
                    headers: {
                        'Content-Type':
                            'application/json',
                        'X-CSRF-TOKEN':
                            document
                                .querySelector(
                                    'meta[name="csrf-token"]'
                                )
                                ?.getAttribute(
                                    'content'
                                ) || '',
                    },
                    body: JSON.stringify({
                        message: editText,
                    }),
                }
            );

            setChatMessages((prev) =>
                prev.map((msg) =>
                    msg.id === messageId
                        ? {
                              ...msg,
                              message: editText,
                          }
                        : msg
                )
            );

            setEditingMessage(null);
        } catch (error) {
            console.error(
                'Failed to edit message:',
                error
            );
        }
    };

    /*
     * Delete message
     */
    const handleDeleteMessage = (
        messageId: number | string
    ) => {
        setDeleteConfirm(messageId);
        setShowDeleteDialog(true);
    };

    const confirmDelete = async () => {
        if (deleteConfirm === null) {
            return;
        }

        try {
            await fetch(
                route(
                    'messenger.delete-message',
                    deleteConfirm
                ),
                {
                    method: 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN':
                            document
                                .querySelector(
                                    'meta[name="csrf-token"]'
                                )
                                ?.getAttribute(
                                    'content'
                                ) || '',
                    },
                }
            );

            setChatMessages((prev) =>
                prev.filter(
                    (msg) =>
                        msg.id !== deleteConfirm
                )
            );

            setDeleteConfirm(null);
            setShowDeleteDialog(false);
        } catch (error) {
            console.error(
                'Failed to delete message:',
                error
            );
        }
    };

    /*
     * Favorite
     */
    const toggleFavorite = async (
        userId: number
    ) => {
        try {
            const response = await fetch(
                route('messenger.toggle-favorite'),
                {
                    method: 'POST',
                    headers: {
                        'Content-Type':
                            'application/json',
                        'X-CSRF-TOKEN':
                            document
                                .querySelector(
                                    'meta[name="csrf-token"]'
                                )
                                ?.getAttribute(
                                    'content'
                                ) || '',
                    },
                    body: JSON.stringify({
                        user_id: userId,
                    }),
                }
            );

            if (response.ok) {
                setFavoriteUsers((prev) =>
                    prev.includes(userId)
                        ? prev.filter(
                              (id) =>
                                  id !== userId
                          )
                        : [...prev, userId]
                );
            }
        } catch (error) {
            console.error(
                'Failed to toggle favorite:',
                error
            );
        }
    };

    /*
     * Pin
     */
    const togglePin = async (
        userId: number
    ) => {
        try {
            if (
                !pinnedUsers.includes(userId) &&
                pinnedUsers.length >= 3
            ) {
                setShowPinLimitDialog(true);
                return;
            }

            const response = await fetch(
                route('messenger.toggle-pin'),
                {
                    method: 'POST',
                    headers: {
                        'Content-Type':
                            'application/json',
                        'X-CSRF-TOKEN':
                            document
                                .querySelector(
                                    'meta[name="csrf-token"]'
                                )
                                ?.getAttribute(
                                    'content'
                                ) || '',
                        'X-Requested-With':
                            'XMLHttpRequest',
                        Accept: 'application/json',
                    },
                    body: JSON.stringify({
                        user_id: userId,
                    }),
                }
            );

            if (response.ok) {
                setPinnedUsers((prev) =>
                    prev.includes(userId)
                        ? prev.filter(
                              (id) =>
                                  id !== userId
                          )
                        : [...prev, userId]
                );
            }
        } catch (error) {
            console.error(
                'Failed to toggle pin:',
                error
            );
        }
    };

    /*
     * Emoji
     */
    const handleEmojiSelect = (
        emoji: string
    ) => {
        setNewMessage(
            (prev) => prev + emoji
        );
        setShowEmojiPicker(false);
    };

    /*
     * Close dropdown outside click
     */
    useEffect(() => {
        const handleClickOutside = (
            event: MouseEvent
        ) => {
            if (
                openDropdown !== null &&
                !(event.target as Element).closest(
                    '.message-action-dropdown'
                )
            ) {
                setOpenDropdown(null);
            }
        };

        document.addEventListener(
            'mousedown',
            handleClickOutside
        );

        return () => {
            document.removeEventListener(
                'mousedown',
                handleClickOutside
            );
        };
    }, [openDropdown]);

    /*
     * User presence management
     */
    useEffect(() => {
        const updatePresence = () => {
            fetch(
                route(
                    'messenger.update-presence'
                ),
                {
                    method: 'POST',
                    headers: {
                        'Content-Type':
                            'application/json',
                        'X-CSRF-TOKEN':
                            document
                                .querySelector(
                                    'meta[name="csrf-token"]'
                                )
                                ?.getAttribute(
                                    'content'
                                ) || '',
                        'X-Requested-With':
                            'XMLHttpRequest',
                        Accept: 'application/json',
                    },
                    body: JSON.stringify({}),
                }
            ).catch(() => {});
        };

        const setOffline = () => {
            const formData =
                new FormData();

            formData.append(
                '_token',
                document
                    .querySelector(
                        'meta[name="csrf-token"]'
                    )
                    ?.getAttribute('content') || ''
            );

            navigator.sendBeacon(
                route('messenger.set-offline'),
                formData
            );
        };

        let timer: ReturnType<
            typeof setTimeout
        >;

        const throttledUpdate = () => {
            clearTimeout(timer);

            timer = setTimeout(
                updatePresence,
                3000
            );
        };

        const events = [
            'mousedown',
            'keypress',
            'scroll',
        ];

        events.forEach((event) =>
            document.addEventListener(
                event,
                throttledUpdate,
                true
            )
        );

        window.addEventListener(
            'beforeunload',
            setOffline
        );

        updatePresence();

        return () => {
            events.forEach((event) =>
                document.removeEventListener(
                    event,
                    throttledUpdate,
                    true
                )
            );

            window.removeEventListener(
                'beforeunload',
                setOffline
            );

            clearTimeout(timer);
            setOffline();
        };
    }, []);

    /*
     * File
     */
    const handleFileSelect = (
        e: React.ChangeEvent<HTMLInputElement>
    ) => {
        const file = e.target.files?.[0];

        if (file) {
            setSelectedFile(file);
            e.target.value = '';
        }
    };

    const removeSelectedFile = () => {
        setSelectedFile(null);
    };

    const getFileIcon = (
        fileName: string
    ) => {
        const ext = fileName
            .split('.')
            .pop()
            ?.toLowerCase();

        if (
            [
                'jpg',
                'jpeg',
                'png',
                'gif',
                'webp',
                'svg',
            ].includes(ext || '')
        ) {
            return '🖼️';
        }

        if (
            [
                'mp4',
                'avi',
                'mov',
                'wmv',
            ].includes(ext || '')
        ) {
            return '🎥';
        }

        if (ext === 'pdf') {
            return '📄';
        }

        if (
            ['doc', 'docx'].includes(
                ext || ''
            )
        ) {
            return '📝';
        }

        return '📎';
    };

    /*
     * Attachment renderer
     */
    const renderAttachment = (
        message: Message
    ) => {
        if (!message.attachment) {
            return null;
        }

        const isOwn =
            message.sender_id ===
            auth.user?.id;

        /*
         * Temporary attachment
         */
        if (message._tempFile) {
            const file =
                message._tempFile;

            const extension =
                file.name
                    .split('.')
                    .pop()
                    ?.toLowerCase() || '';

            const isImage = [
                'jpg',
                'jpeg',
                'png',
                'gif',
                'webp',
                'svg',
            ].includes(extension);

            if (isImage) {
                return (
                    <div className="mt-2">
                        <img
                            src={URL.createObjectURL(
                                file
                            )}
                            alt="Attachment"
                            className="max-w-full sm:max-w-xs max-h-64 rounded-lg object-contain"
                        />
                    </div>
                );
            }

            return (
                <div
                    className={`mt-2 flex items-center gap-2 p-2 rounded-lg ${
                        isOwn
                            ? 'bg-white/20 text-white'
                            : 'bg-gray-100 dark:bg-slate-700/70 text-gray-900 dark:text-gray-100 border border-gray-200 dark:border-slate-600'
                    }`}
                >
                    <span className="text-lg">
                        {getFileIcon(
                            file.name
                        )}
                    </span>

                    <span className="text-sm truncate flex-1">
                        {file.name}
                    </span>
                </div>
            );
        }

        /*
         * Existing attachment
         */
        const fileName =
            message.attachment
                .split('/')
                .pop() || '';

        const extension =
            fileName
                .split('.')
                .pop()
                ?.toLowerCase() || '';

        const isImage = [
            'jpg',
            'jpeg',
            'png',
            'gif',
            'webp',
            'svg',
        ].includes(extension);

        const filePath = getImagePath(
            message.attachment,
            pageProps
        );

        if (isImage) {
            return (
                <div className="mt-2">
                    <img
                        src={filePath}
                        alt="Attachment"
                        className="max-w-full sm:max-w-xs max-h-64 rounded-lg cursor-pointer object-contain"
                        onClick={() =>
                            window.open(
                                filePath,
                                '_blank'
                            )
                        }
                    />
                </div>
            );
        }

        return (
            <div
                className={`mt-2 flex items-center gap-2 p-2 rounded-lg ${
                    isOwn
                        ? 'bg-white/20 text-white'
                        : 'bg-gray-100 dark:bg-slate-700/70 text-gray-900 dark:text-gray-100 border border-gray-200 dark:border-slate-600'
                }`}
            >
                <span className="text-lg">
                    {getFileIcon(fileName)}
                </span>

                <span className="text-sm truncate flex-1">
                    {fileName}
                </span>

                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={() =>
                        window.open(
                            filePath,
                            '_blank'
                        )
                    }
                    className={`h-6 w-6 p-0 text-current ${
                        isOwn
                            ? 'hover:bg-white/20'
                            : 'hover:bg-gray-200 dark:hover:bg-slate-600'
                    }`}
                >
                    <Download className="h-3 w-3" />
                </Button>
            </div>
        );
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                {
                    label: t('Messenger'),
                },
            ]}
            pageTitle={t('Messenger')}
        >
            <Head title={t('Messenger')} />

            <div className="flex gap-4 lg:gap-6 h-[calc(100vh-140px)] sm:h-[calc(100vh-120px)] lg:h-[calc(100vh-100px)] min-h-0">
                {/* Users sidebar */}
                <Card className={`w-full lg:w-80 flex-shrink-0 flex flex-col h-full border-gray-200 dark:border-slate-800 dark:bg-slate-900 ${selectedUser ? 'hidden lg:flex' : 'flex'}`}>
                    <CardHeader className="p-3.5 sm:p-6 pb-3 sm:pb-3 flex-shrink-0">
                        <div className="flex items-center gap-3 mb-4">
                            <div className="p-2 bg-primary/10 rounded-lg">
                                <MessageCircle className="h-5 w-5 text-primary" />
                            </div>

                            <h2 className="font-semibold text-gray-900 dark:text-gray-100">
                                {t('Conversations')}
                            </h2>
                        </div>

                        <div className="flex gap-1 mb-4 p-1 bg-gray-100 dark:bg-slate-800 rounded-lg">
                            <Button
                                variant={
                                    activeTab ===
                                    'users'
                                        ? 'default'
                                        : 'ghost'
                                }
                                size="sm"
                                onClick={() =>
                                    setActiveTab(
                                        'users'
                                    )
                                }
                                className={`flex-1 h-8 ${
                                    activeTab ===
                                    'users'
                                        ? ''
                                        : 'text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-200'
                                }`}
                            >
                                {t('All Users')}
                            </Button>

                            <Button
                                variant={
                                    activeTab ===
                                    'favorites'
                                        ? 'default'
                                        : 'ghost'
                                }
                                size="sm"
                                onClick={() =>
                                    setActiveTab(
                                        'favorites'
                                    )
                                }
                                className={`flex-1 h-8 ${
                                    activeTab ===
                                    'favorites'
                                        ? ''
                                        : 'text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-200'
                                }`}
                            >
                                {t('Favorites')}
                            </Button>
                        </div>

                        <div className="relative">
                            <Search className="absolute left-3 rtl:left-auto rtl:right-3 top-1/2 -translate-y-1/2 h-4 w-4 text-gray-400 dark:text-gray-500" />

                            <Input
                                placeholder={t(
                                    'Search users...'
                                )}
                                value={
                                    searchQuery
                                }
                                onChange={(e) =>
                                    setSearchQuery(
                                        e.target
                                            .value
                                    )
                                }
                                className="pl-10 rtl:pl-3 rtl:pr-10 bg-white dark:bg-slate-800 dark:border-slate-700 dark:text-gray-100 dark:placeholder:text-gray-500"
                            />
                        </div>
                    </CardHeader>

                    <CardContent className="flex-1 p-0 overflow-hidden min-h-0">
                        <div
                            className="h-full overflow-y-auto"
                            style={{
                                scrollbarWidth:
                                    'none',
                                msOverflowStyle:
                                    'none',
                            }}
                        >
                            {filteredUsers.map(
                                (
                                    user: ChatUser
                                ) => {
                                    const isSelected =
                                        selectedUser?.id ===
                                        user.id;

                                    const isPinned =
                                        pinnedUsers.includes(
                                            user.id
                                        );

                                    const isFavorite =
                                        favoriteUsers.includes(
                                            user.id
                                        );

                                    const lastMessageText =
                                        user
                                            .last_message
                                            ? user
                                                  .last_message
                                                  .body ||
                                              user
                                                  .last_message
                                                  .message ||
                                              (user
                                                  .last_message
                                                  .attachment
                                                  ? t(
                                                        '📎 Attachment'
                                                    )
                                                  : t(
                                                        'No messages yet'
                                                    ))
                                            : t(
                                                  'No messages yet'
                                              );

                                    return (
                                        <div
                                            key={
                                                user.id
                                            }
                                            onClick={() =>
                                                handleUserSelect(
                                                    user
                                                )
                                            }
                                            className={`group flex items-center gap-3 p-3 cursor-pointer transition-all duration-150 border-b border-gray-100 dark:border-slate-800/80 ${
                                                isSelected
                                                    ? 'bg-gray-100 dark:bg-slate-800 border-r-4 rtl:border-r-0 rtl:border-l-4 border-primary'
                                                    : isPinned
                                                    ? 'bg-blue-50/70 dark:bg-blue-950/30 hover:bg-blue-100/60 dark:hover:bg-blue-950/50 border-l-2 rtl:border-l-0 rtl:border-r-2 border-blue-300 dark:border-blue-500'
                                                    : 'hover:bg-gray-50 dark:hover:bg-slate-800/60'
                                            }`}
                                        >
                                            <div className="relative flex-shrink-0">
                                                <Avatar className="h-12 w-12">
                                                    <AvatarImage
                                                        src={getImagePath(
                                                            user.avatar ||
                                                                '',
                                                            pageProps
                                                        )}
                                                        alt={
                                                            user.name
                                                        }
                                                    />

                                                    <AvatarFallback className="bg-gradient-to-br from-primary/20 to-primary/10">
                                                        <UserIcon className="h-6 w-6 text-primary" />
                                                    </AvatarFallback>
                                                </Avatar>

                                                {isPinned && (
                                                    <div className="absolute -top-1 -left-1 rtl:-left-auto rtl:-right-1 bg-blue-500 text-white rounded-full w-5 h-5 flex items-center justify-center text-xs shadow-sm">
                                                        📌
                                                    </div>
                                                )}

                                                <div
                                                    className={`absolute -bottom-0.5 -right-0.5 rtl:-right-auto rtl:-left-0.5 h-3.5 w-3.5 rounded-full border-2 border-white dark:border-slate-900 ${
                                                        user.is_online
                                                            ? presenceDot(user.presence_status)
                                                            : 'bg-gray-400 dark:bg-gray-500'
                                                    }`}
                                                />
                                            </div>

                                            <div className="flex-1 min-w-0">
                                                <div className="flex items-center justify-between gap-2 mb-1">
                                                    <p className="font-semibold text-sm text-gray-900 dark:text-gray-100 truncate">
                                                        {
                                                            user.name
                                                        }
                                                    </p>

                                                    <div className="flex items-center gap-1 flex-shrink-0">
                                                        {user.last_message && (
                                                            <span className="text-xs text-gray-500 dark:text-gray-400">
                                                                {new Date(
                                                                    user
                                                                        .last_message
                                                                        .created_at
                                                                ).toLocaleTimeString(
                                                                    [],
                                                                    {
                                                                        hour: '2-digit',
                                                                        minute: '2-digit',
                                                                    }
                                                                )}
                                                            </span>
                                                        )}

                                                        {user.unread_count >
                                                            0 && (
                                                            <div className="bg-green-500 text-white rounded-full min-w-[18px] h-[18px] flex items-center justify-center text-xs font-medium">
                                                                {user.unread_count >
                                                                9
                                                                    ? '9+'
                                                                    : user.unread_count}
                                                            </div>
                                                        )}
                                                    </div>
                                                </div>

                                                <div className="flex items-center justify-between gap-2">
                                                    <p className="text-xs text-gray-500 dark:text-gray-400 truncate flex-1">
                                                        {lastMessageText.length >
                                                        20
                                                            ? `${lastMessageText.substring(
                                                                  0,
                                                                  20
                                                              )}...`
                                                            : lastMessageText}
                                                    </p>

                                                    <div className="flex items-center gap-1 opacity-0 group-hover:opacity-100 transition-opacity ml-2 rtl:ml-0 rtl:mr-2">
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="sm"
                                                            onClick={(
                                                                e
                                                            ) => {
                                                                e.stopPropagation();
                                                                togglePin(
                                                                    user.id
                                                                );
                                                            }}
                                                            className="h-6 w-6 p-0 hover:bg-gray-200/60 dark:hover:bg-slate-700"
                                                            title={
                                                                isPinned
                                                                    ? t(
                                                                          'Unpin chat'
                                                                      )
                                                                    : t(
                                                                          'Pin chat'
                                                                      )
                                                            }
                                                        >
                                                            {isPinned ? (
                                                                <PinOff className="h-3 w-3 text-blue-500 dark:text-blue-400" />
                                                            ) : (
                                                                <Pin className="h-3 w-3 text-gray-400 dark:text-gray-500" />
                                                            )}
                                                        </Button>

                                                        {auth.user?.permissions?.includes(
                                                            'toggle-favorite-messages'
                                                        ) && (
                                                            <Button
                                                                type="button"
                                                                variant="ghost"
                                                                size="sm"
                                                                onClick={(
                                                                    e
                                                                ) => {
                                                                    e.stopPropagation();
                                                                    toggleFavorite(
                                                                        user.id
                                                                    );
                                                                }}
                                                                className="h-6 w-6 p-0 hover:bg-gray-200/60 dark:hover:bg-slate-700"
                                                                title={
                                                                    isFavorite
                                                                        ? t(
                                                                              'Remove from favorites'
                                                                          )
                                                                        : t(
                                                                              'Add to favorites'
                                                                          )
                                                                }
                                                            >
                                                                <Star
                                                                    className={`h-4 w-4 ${
                                                                        isFavorite
                                                                            ? 'text-yellow-500 fill-current'
                                                                            : 'text-gray-400 dark:text-gray-500'
                                                                    }`}
                                                                />
                                                            </Button>
                                                        )}
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    );
                                }
                            )}

                            {filteredUsers.length ===
                                0 && (
                                <div className="text-center py-12 text-gray-500 dark:text-gray-400">
                                    <div className="p-4 bg-gray-50 dark:bg-slate-800 rounded-full w-16 h-16 mx-auto mb-4 flex items-center justify-center">
                                        <UserIcon className="h-8 w-8 text-gray-300 dark:text-gray-600" />
                                    </div>

                                    <p className="text-sm font-medium dark:text-gray-300">
                                        {t(
                                            'No users found'
                                        )}
                                    </p>

                                    <p className="text-xs mt-1 dark:text-gray-500">
                                        {t(
                                            'Try adjusting your search'
                                        )}
                                    </p>
                                </div>
                            )}
                        </div>
                    </CardContent>
                </Card>

                {/* Chat area */}
                <Card className={`flex-1 min-w-0 flex flex-col h-full border-gray-200 dark:border-slate-800 dark:bg-slate-900 ${selectedUser ? 'flex' : 'hidden lg:flex'}`}>
                    {selectedUser && (
                        <CardHeader className="p-3 sm:p-4 md:p-6 pb-3 sm:pb-3 md:pb-3 border-b border-gray-200 dark:border-slate-800 flex-shrink-0">
                            <div className="flex items-center gap-2 sm:gap-3 min-w-0">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => setSelectedUser(null)}
                                    className="lg:hidden p-1.5 h-8 w-8 text-gray-500 hover:text-gray-900 dark:text-gray-400 dark:hover:text-gray-100 -ms-1 me-0.5 shrink-0"
                                    aria-label={t('Back')}
                                >
                                    <ArrowLeft className="h-5 w-5 rtl:rotate-180" />
                                </Button>

                                <Avatar className="h-9 w-9 sm:h-10 sm:w-10 shrink-0">
                                    <AvatarImage
                                        src={getImagePath(
                                            selectedUser.avatar ||
                                                '',
                                            pageProps
                                        )}
                                        alt={
                                            selectedUser.name
                                        }
                                    />

                                    <AvatarFallback className="bg-gradient-to-br from-primary/20 to-primary/10">
                                        <UserIcon className="h-5 w-5 text-primary" />
                                    </AvatarFallback>
                                </Avatar>

                                <div className="min-w-0 flex-1">
                                    <h3 className="font-semibold text-gray-900 dark:text-gray-100 truncate text-sm sm:text-base">
                                        {
                                            selectedUser.name
                                        }
                                    </h3>

                                    <p className="text-xs sm:text-sm text-gray-500 dark:text-gray-400 truncate">
                                        {selectedUser.is_online
                                            ? t(
                                                  presenceLabel(selectedUser.presence_status)
                                              )
                                            : t(
                                                  'Offline'
                                              )}
                                    </p>
                                </div>
                            </div>
                        </CardHeader>
                    )}

                    <CardContent className="flex-1 p-0 flex flex-col min-h-0">
                        {selectedUser ? (
                            <>
                                {/* Messages */}
                                <div
                                    className="flex-1 p-3 sm:p-4 md:p-6 overflow-y-auto min-h-0"
                                    ref={
                                        messagesContainerRef
                                    }
                                    onScroll={
                                        handleScroll
                                    }
                                    style={{
                                        scrollbarWidth:
                                            'none',
                                        msOverflowStyle:
                                            'none',
                                    }}
                                >
                                    {isLoadingMessages &&
                                        currentPage >
                                            1 && (
                                            <div className="flex justify-center py-3 mb-2">
                                                <div className="text-xs text-gray-500 dark:text-gray-400 bg-gray-100 dark:bg-slate-800 border border-transparent dark:border-slate-700 px-3 py-1 rounded-full animate-pulse">
                                                    {t(
                                                        'Loading messages...'
                                                    )}
                                                </div>
                                            </div>
                                        )}

                                    <div className="space-y-4 min-h-full">
                                        {chatMessages.length >
                                        0 ? (
                                            chatMessages.map(
                                                (
                                                    message
                                                ) => {
                                                    const isOwnMessage =
                                                        message.sender_id ===
                                                        auth.user
                                                            .id;

                                                    return (
                                                        <div
                                                            key={
                                                                message.id
                                                            }
                                                            className={`group flex mb-2 items-end gap-2 ${
                                                                isOwnMessage
                                                                    ? 'justify-end'
                                                                    : 'justify-start'
                                                            }`}
                                                        >
                                                            {/* Incoming message actions */}
                                                            {!isOwnMessage &&
                                                                 auth.user?.permissions?.includes(
                                                                    'delete-messages'
                                                                ) && (
                                                                    <div className="relative message-action-dropdown opacity-100 sm:opacity-0 sm:group-hover:opacity-100 transition-opacity">
                                                                        <Button
                                                                            type="button"
                                                                            variant="ghost"
                                                                            size="sm"
                                                                            onClick={() =>
                                                                                setOpenDropdown(
                                                                                    openDropdown ===
                                                                                        message.id
                                                                                        ? null
                                                                                        : message.id
                                                                                )
                                                                            }
                                                                            className="h-6 w-6 p-0 rounded-full text-gray-400 dark:text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 hover:bg-gray-100 dark:hover:bg-slate-700"
                                                                        >
                                                                            <MoreVertical className="h-4 w-4" />
                                                                        </Button>

                                                                        {openDropdown ===
                                                                            message.id && (
                                                                            <div className="absolute left-0 rtl:left-auto rtl:right-0 top-7 bg-white dark:bg-slate-800 shadow-xl rounded-lg py-2 min-w-[140px] z-20 border border-gray-200 dark:border-slate-700">
                                                                                <button
                                                                                    type="button"
                                                                                    onClick={() => {
                                                                                        handleDeleteMessage(
                                                                                            message.id
                                                                                        );
                                                                                        setOpenDropdown(
                                                                                            null
                                                                                        );
                                                                                    }}
                                                                                    className="w-full px-4 py-2 text-left rtl:text-right text-sm text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-950/40 flex items-center gap-3 transition-colors"
                                                                                >
                                                                                    <Trash2 className="h-4 w-4 text-red-500 dark:text-red-400" />
                                                                                    {t(
                                                                                        'Delete'
                                                                                    )}
                                                                                </button>
                                                                            </div>
                                                                        )}
                                                                    </div>
                                                                )}

                                                            {/* Message bubble */}
                                                            <div className="max-w-[85%] sm:max-w-[75%] lg:max-w-[70%] min-w-0">
                                                                <div
                                                                    className={`relative px-3 py-2 rounded-lg shadow-sm ${
                                                                        isOwnMessage
                                                                            ? 'bg-primary text-white rounded-br-sm rtl:rounded-br-lg rtl:rounded-bl-sm'
                                                                            : 'bg-white dark:bg-slate-800 text-gray-900 dark:text-gray-100 border border-gray-200 dark:border-slate-700 rounded-bl-sm rtl:rounded-bl-lg rtl:rounded-br-sm'
                                                                    }`}
                                                                    onDoubleClick={() =>
                                                                        isOwnMessage &&
                                                                        handleEditMessage(
                                                                            message
                                                                        )
                                                                    }
                                                                >
                                                                    {editingMessage ===
                                                                    message.id ? (
                                                                        <div className="flex gap-2">
                                                                            <input
                                                                                value={
                                                                                    editText
                                                                                }
                                                                                onChange={(
                                                                                    e
                                                                                ) =>
                                                                                    setEditText(
                                                                                        e
                                                                                            .target
                                                                                            .value
                                                                                    )
                                                                                }
                                                                                className="flex-1 bg-transparent border-b border-white/50 text-sm outline-none min-w-0"
                                                                                onKeyDown={(
                                                                                    e
                                                                                ) => {
                                                                                    if (
                                                                                        e.key ===
                                                                                        'Enter'
                                                                                    ) {
                                                                                        handleSaveEdit(
                                                                                            message.id
                                                                                        );
                                                                                    }

                                                                                    if (
                                                                                        e.key ===
                                                                                        'Escape'
                                                                                    ) {
                                                                                        setEditingMessage(
                                                                                            null
                                                                                        );
                                                                                    }
                                                                                }}
                                                                                autoFocus
                                                                            />

                                                                            {auth.user?.permissions?.includes(
                                                                                'edit-messages'
                                                                            ) && (
                                                                                <>
                                                                                    <button
                                                                                        type="button"
                                                                                        onClick={() =>
                                                                                            handleSaveEdit(
                                                                                                message.id
                                                                                            )
                                                                                        }
                                                                                        className="text-xs opacity-70 hover:opacity-100"
                                                                                    >
                                                                                        ✓
                                                                                    </button>

                                                                                    <button
                                                                                        type="button"
                                                                                        onClick={() =>
                                                                                            setEditingMessage(
                                                                                                null
                                                                                            )
                                                                                        }
                                                                                        className="text-xs opacity-70 hover:opacity-100"
                                                                                    >
                                                                                        ✕
                                                                                    </button>
                                                                                </>
                                                                            )}
                                                                        </div>
                                                                    ) : (
                                                                        <>
                                                                            {message.message && (
                                                                                <p className="text-sm leading-relaxed break-words whitespace-pre-wrap">
                                                                                    {
                                                                                        message.message
                                                                                    }
                                                                                </p>
                                                                            )}

                                                                            {renderAttachment(
                                                                                message
                                                                            )}
                                                                        </>
                                                                    )}

                                                                    <div className="flex items-center justify-end gap-1 mt-1">
                                                                        <span
                                                                            className={`text-xs ${
                                                                                isOwnMessage
                                                                                    ? 'text-primary-100/90'
                                                                                    : 'text-gray-500 dark:text-gray-400'
                                                                            }`}
                                                                        >
                                                                            {new Date(
                                                                                message.created_at
                                                                            ).toLocaleTimeString(
                                                                                [],
                                                                                {
                                                                                    hour: '2-digit',
                                                                                    minute: '2-digit',
                                                                                }
                                                                            )}
                                                                        </span>

                                                                        {isOwnMessage && (
                                                                            <span
                                                                                className={`text-xs ${
                                                                                    message.is_read
                                                                                        ? 'text-blue-200'
                                                                                        : 'text-primary-200'
                                                                                }`}
                                                                            >
                                                                                {message.is_read ? (
                                                                                    <CheckCheck className="h-3 w-3" />
                                                                                ) : (
                                                                                    <Check className="h-3 w-3" />
                                                                                )}
                                                                            </span>
                                                                        )}
                                                                    </div>
                                                                </div>
                                                            </div>

                                                            {/* Own message actions */}
                                                            {isOwnMessage &&
                                                                (auth.user?.permissions?.includes(
                                                                    'edit-messages'
                                                                ) ||
                                                                    auth.user?.permissions?.includes(
                                                                        'delete-messages'
                                                                    )) && (
                                                                    <div className="relative message-action-dropdown opacity-100 sm:opacity-0 sm:group-hover:opacity-100 transition-opacity">
                                                                        <Button
                                                                            type="button"
                                                                            variant="ghost"
                                                                            size="sm"
                                                                            onClick={() =>
                                                                                setOpenDropdown(
                                                                                    openDropdown ===
                                                                                        message.id
                                                                                        ? null
                                                                                        : message.id
                                                                                )
                                                                            }
                                                                            className="h-6 w-6 p-0 rounded-full text-gray-400 dark:text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 hover:bg-gray-100 dark:hover:bg-slate-700"
                                                                        >
                                                                            <MoreVertical className="h-4 w-4" />
                                                                        </Button>

                                                                        {openDropdown ===
                                                                            message.id && (
                                                                            <div className="absolute right-0 rtl:right-auto rtl:left-0 top-7 bg-white dark:bg-slate-800 shadow-xl rounded-lg py-2 min-w-[140px] z-20 border border-gray-200 dark:border-slate-700">
                                                                                {auth.user?.permissions?.includes(
                                                                                    'edit-messages'
                                                                                ) && (
                                                                                    <button
                                                                                        type="button"
                                                                                        onClick={() => {
                                                                                            handleEditMessage(
                                                                                                message
                                                                                            );
                                                                                            setOpenDropdown(
                                                                                                null
                                                                                            );
                                                                                        }}
                                                                                        className="w-full px-4 py-2 text-left rtl:text-right text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-slate-700/60 flex items-center gap-3 transition-colors"
                                                                                    >
                                                                                        <Edit className="h-4 w-4 text-blue-500 dark:text-blue-400" />
                                                                                        {t(
                                                                                            'Edit'
                                                                                        )}
                                                                                    </button>
                                                                                )}

                                                                                {auth.user?.permissions?.includes(
                                                                                    'delete-messages'
                                                                                ) && (
                                                                                    <button
                                                                                        type="button"
                                                                                        onClick={() => {
                                                                                            handleDeleteMessage(
                                                                                                message.id
                                                                                            );
                                                                                            setOpenDropdown(
                                                                                                null
                                                                                            );
                                                                                        }}
                                                                                        className="w-full px-4 py-2 text-left rtl:text-right text-sm text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-950/40 flex items-center gap-3 transition-colors"
                                                                                    >
                                                                                        <Trash2 className="h-4 w-4 text-red-500 dark:text-red-400" />
                                                                                        {t(
                                                                                            'Delete'
                                                                                        )}
                                                                                    </button>
                                                                                )}
                                                                            </div>
                                                                        )}
                                                                    </div>
                                                                )}
                                                        </div>
                                                    );
                                                }
                                            )
                                        ) : (
                                            <div className="flex items-center justify-center h-full text-gray-500 dark:text-gray-400">
                                                <p>
                                                    {t(
                                                        'No messages yet. Start the conversation!'
                                                    )}
                                                </p>
                                            </div>
                                        )}
                                    </div>

                                    <div
                                        ref={
                                            messagesEndRef
                                        }
                                    />
                                </div>

                                <Separator className="dark:bg-slate-800" />

                                {/* Message input */}
                                <div className="p-3 sm:p-4 md:p-6 flex-shrink-0 border-t border-gray-100 dark:border-slate-800">
                                    <div className="relative">
                                        <EmojiPicker
                                            onEmojiSelect={
                                                handleEmojiSelect
                                            }
                                            className={`absolute bottom-full mb-2 right-0 rtl:right-auto rtl:left-0 z-30 max-w-[calc(100vw-2rem)] sm:max-w-none ${
                                                showEmojiPicker
                                                    ? ''
                                                    : 'hidden'
                                            }`}
                                        />

                                        <form
                                            onSubmit={
                                                handleSendMessage
                                            }
                                        >
                                            <div className="flex items-center gap-2 sm:gap-3">
                                                <div className="relative flex-1 min-w-0">
                                                    {selectedFile && (
                                                        <div className="absolute left-2 sm:left-3 rtl:left-auto rtl:right-2 sm:rtl:right-3 top-1/2 -translate-y-1/2 flex items-center gap-1 bg-gray-100 dark:bg-slate-700 border border-gray-200 dark:border-slate-600 rounded px-1.5 py-0.5 sm:px-2 sm:py-1 z-10 text-gray-800 dark:text-gray-200 max-w-[38%] sm:max-w-[45%]">
                                                            <span className="text-xs">
                                                                {getFileIcon(
                                                                    selectedFile.name
                                                                )}
                                                            </span>

                                                            <span className="text-xs font-medium truncate">
                                                                {
                                                                    selectedFile.name
                                                                }
                                                            </span>

                                                            <Button
                                                                type="button"
                                                                variant="ghost"
                                                                size="sm"
                                                                onClick={
                                                                    removeSelectedFile
                                                                }
                                                                className="h-4 w-4 p-0 text-gray-400 dark:text-gray-400 hover:text-red-500 dark:hover:text-red-400"
                                                             >
                                                                <X className="h-2 w-2" />
                                                            </Button>
                                                        </div>
                                                    )}

                                                    <Input
                                                        value={
                                                            newMessage
                                                        }
                                                        onChange={(
                                                            e
                                                        ) =>
                                                            setNewMessage(
                                                                e
                                                                    .target
                                                                    .value
                                                            )
                                                        }
                                                        placeholder={
                                                            selectedFile
                                                                ? t(
                                                                      'Add a caption...'
                                                                  )
                                                                : t(
                                                                      'Type a message...'
                                                                  )
                                                        }
                                                        className={`pr-16 sm:pr-20 rtl:pr-4 rtl:pl-16 sm:rtl:pl-20 py-2.5 sm:py-3 text-sm bg-white dark:bg-slate-800 border-gray-200 dark:border-slate-700 text-gray-900 dark:text-gray-100 placeholder:text-gray-400 dark:placeholder:text-gray-500 focus-visible:ring-primary ${
                                                            selectedFile
                                                                ? 'pl-28 sm:pl-32 rtl:pl-4 rtl:pr-28 sm:rtl:pr-32'
                                                                : ''
                                                        }`}
                                                        disabled={
                                                            !auth.user?.permissions?.includes(
                                                                'send-messages'
                                                            )
                                                        }
                                                    />

                                                    <div className="absolute right-2 sm:right-3 rtl:right-auto rtl:left-2 sm:rtl:left-3 top-1/2 -translate-y-1/2 flex items-center gap-0.5 sm:gap-1">
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="sm"
                                                            onClick={() =>
                                                                setShowEmojiPicker(
                                                                    !showEmojiPicker
                                                                )
                                                            }
                                                            className="h-7 w-7 sm:h-8 sm:w-8 p-0 text-gray-400 dark:text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 hover:bg-gray-100 dark:hover:bg-slate-700"
                                                        >
                                                            <Smile className="h-4 w-4" />
                                                        </Button>

                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="sm"
                                                            onClick={() =>
                                                                fileInputRef.current?.click()
                                                            }
                                                            className="h-7 w-7 sm:h-8 sm:w-8 p-0 text-gray-400 dark:text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 hover:bg-gray-100 dark:hover:bg-slate-700"
                                                        >
                                                            <Paperclip className="h-4 w-4" />
                                                        </Button>
                                                    </div>
                                                </div>

                                                {auth.user?.permissions?.includes(
                                                    'send-messages'
                                                ) && (
                                                    <Button
                                                        type="submit"
                                                        disabled={
                                                            !newMessage.trim() &&
                                                            !selectedFile
                                                        }
                                                        className="h-9 w-9 sm:h-10 sm:w-10 p-0 flex-shrink-0"
                                                    >
                                                        <Send className="h-4 w-4 rtl:rotate-180" />
                                                    </Button>
                                                )}
                                            </div>
                                        </form>

                                        <Input
                                            ref={
                                                fileInputRef
                                            }
                                            type="file"
                                            onChange={
                                                handleFileSelect
                                            }
                                            className="hidden"
                                            accept="image/*,video/*,.pdf,.doc,.docx"
                                            disabled={
                                                !auth.user?.permissions?.includes(
                                                    'send-messages'
                                                )
                                            }
                                        />
                                    </div>
                                </div>
                            </>
                        ) : (
                            /* Empty state */
                            <div className="flex-1 flex items-center justify-center">
                                <div className="text-center text-gray-500 dark:text-gray-400 px-6">
                                    <div className="p-6 bg-primary/5 dark:bg-primary/10 rounded-full w-24 h-24 mx-auto mb-6 flex items-center justify-center">
                                        <MessageCircle className="h-12 w-12 text-primary/60 dark:text-primary/70" />
                                    </div>

                                    <h3 className="text-xl font-semibold text-gray-900 dark:text-gray-100 mb-2">
                                        {t(
                                            'Select a conversation'
                                        )}
                                    </h3>

                                    <p className="text-gray-500 dark:text-gray-400">
                                        {t(
                                            'Choose a user from the list to start messaging'
                                        )}
                                    </p>
                                </div>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>

            {/* Delete confirmation */}
            <ConfirmationDialog
                open={showDeleteDialog}
                onOpenChange={(open) => {
                    setShowDeleteDialog(open);

                    if (!open) {
                        setDeleteConfirm(null);
                    }
                }}
                onConfirm={confirmDelete}
                title={t('Delete Message')}
                message={t(
                    'Are you sure you want to delete this message? This action cannot be undone.'
                )}
                confirmText={t('Delete')}
                variant="destructive"
            />

            {/* Pin limit */}
            <ConfirmationDialog
                open={showPinLimitDialog}
                onOpenChange={
                    setShowPinLimitDialog
                }
                onConfirm={() =>
                    setShowPinLimitDialog(false)
                }
                title={t('Pin Limit Reached')}
                message={t(
                    'You can only pin up to 3 chats. Please unpin a chat first to pin this one.'
                )}
                confirmText={t('OK')}
            />
        </AuthenticatedLayout>
    );
}