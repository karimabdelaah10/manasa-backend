#!/bin/sh
# Root .env (Docker settings). Run once from the project root.
echo "in create_env_file.sh"
cp .env.example .env
echo "USER_ID=$(id -u)" >> .env
echo "GROUP_ID=$(id -g)" >> .env
